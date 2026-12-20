<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** P06/P10: Site-local submission state and bounded abuse records. */
class YBPCXF_Spam_Storage {
	const SCHEMA = '2';

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ybpcxf_spam';
	}

	public static function install() {
		if ( self::SCHEMA === get_option( 'ybpcxf_spam_schema' ) ) {
			return is_string( get_option( 'ybpcxf_spam_key' ) ) && strlen( get_option( 'ybpcxf_spam_key' ) ) >= 32;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		$collation = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $table (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(16) NOT NULL,
			form_id bigint unsigned NOT NULL,
			key_hash char(64) NOT NULL,
			source_hash varchar(64) NOT NULL DEFAULT '',
			content_hash varchar(64) NOT NULL DEFAULT '',
			status varchar(24) NOT NULL,
			owner varchar(36) NOT NULL DEFAULT '',
			created bigint unsigned NOT NULL,
			updated bigint unsigned NOT NULL,
			expires bigint unsigned NOT NULL,
			details longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY record_key (kind,form_id,key_hash),
			KEY source_window (kind,form_id,source_hash,created),
			KEY content_lookup (kind,form_id,source_hash,content_hash,updated),
			KEY expiration (kind,expires),
			KEY statuses (kind,status,updated)
		) ENGINE=InnoDB $collation;" );
		$engine = $wpdb->get_var( $wpdb->prepare(
			'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			$table
		) );
		if ( 'InnoDB' !== $engine ) {
			return false;
		}
		// Keep already-recorded normal submissions during upgrade; temporary rows keep their own expiry.
		$flag = '%' . $wpdb->esc_like( '"classification_flag":0' ) . '%';
		$values = '%' . $wpdb->esc_like( '"values":{' ) . '%';
		if ( false === $wpdb->query( $wpdb->prepare(
			"UPDATE $table SET expires=0 WHERE kind='receipt' AND status='ACCEPTED' AND expires>0 AND details LIKE %s AND details LIKE %s",
			$flag, $values
		) ) ) {
			return false;
		}
		add_option( 'ybpcxf_spam_key', wp_generate_password( 64, true, true ), '', false );
		update_option( 'ybpcxf_spam_schema', self::SCHEMA, false );
		return true;
	}

	public static function hash( $purpose, $data ) {
		return hash_hmac( 'sha256', $purpose . "\0" . $data, (string) get_option( 'ybpcxf_spam_key' ) );
	}

	private static function clock() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT UNIX_TIMESTAMP()' );
	}

	private static function insert( $kind, $form_id, $key, $source, $content, $status, $owner, $now, $expires, $details = array() ) {
		global $wpdb;
		$json = wp_json_encode( $details );
		if ( false === $json ) {
			return false;
		}
		$ok = $wpdb->insert( self::table(), array(
			'kind' => $kind, 'form_id' => $form_id, 'key_hash' => $key,
			'source_hash' => $source, 'content_hash' => $content, 'status' => $status,
			'owner' => $owner, 'created' => $now, 'updated' => $now, 'expires' => $expires,
			'details' => $json,
		) );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	public static function reserve( $form_id, $token, $source, $content, $standard ) {
		global $wpdb;
		if ( ! self::install() ) {
			return array( 'status' => 'TEMP_ERROR' );
		}
		$table = self::table();
		$key = self::hash( 'submission', $form_id . '|' . $token . '|' . $source . '|' . $content );
		$lock = 'ybpcxf_' . substr( hash( 'sha256', DB_NAME . '|' . $table . '|' . $form_id ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
			return array( 'status' => 'TEMP_ERROR' );
		}
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
			$outcome = self::reserve_locked( $form_id, $key, $source, $content, $standard );
			$sql = in_array( $outcome['status'], array( 'RESERVED', 'DUPLICATE' ), true ) ? 'COMMIT' : 'ROLLBACK';
			if ( false === $wpdb->query( $sql ) ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
			return $outcome;
		} finally {
			$wpdb->query( 'ROLLBACK' );
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function reserve_locked( $form_id, $key, $source, $content, $standard ) {
		global $wpdb;
		$table = self::table();
		$now = self::clock();
		$owner = wp_generate_uuid4();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM $table WHERE kind='receipt' AND form_id=%d AND key_hash=%s FOR UPDATE",
			$form_id, $key
		), ARRAY_A );
		if ( ! $now || $wpdb->last_error ) {
			return array( 'status' => 'TEMP_ERROR' );
		}
		if ( $row && (int) $row['expires'] && (int) $row['expires'] <= $now ) {
			if ( false === $wpdb->delete( $table, array( 'id' => $row['id'] ) ) ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
			$row = null;
		}
		if ( ! $row ) {
			$alias = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM $table WHERE kind='alias' AND form_id=%d AND key_hash=%s AND expires>%d FOR UPDATE",
				$form_id, $key, $now
			) );
			if ( $wpdb->last_error ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
			if ( $alias ) {
				return array( 'status' => 'DUPLICATE' );
			}
		}
		if ( ! $row && $standard && '' !== $source ) {
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM $table WHERE kind='receipt' AND form_id=%d AND source_hash=%s AND content_hash=%s
				AND (expires=0 OR expires>%d) AND (status NOT IN ('ACCEPTED','SPAM') OR updated>%d)
				ORDER BY id DESC LIMIT 1 FOR UPDATE",
				$form_id, $source, $content, $now, $now - 600
			), ARRAY_A );
			if ( $wpdb->last_error ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
		}
		if ( $row ) {
			switch ( $row['status'] ) {
				case 'ACCEPTED':
					if ( $row['key_hash'] !== $key ) {
						$wpdb->query( $wpdb->prepare(
							"DELETE FROM $table WHERE kind='alias' AND form_id=%d AND key_hash=%s AND expires<=%d",
							$form_id, $key, $now
						) );
						$alias_expires = (int) $row['expires'] ?: $now + HOUR_IN_SECONDS;
						if ( $wpdb->last_error || ! self::insert( 'alias', $form_id, $key, '', '', '', '', $now, $alias_expires ) ) {
							return array( 'status' => 'TEMP_ERROR' );
						}
					}
					return array( 'status' => 'DUPLICATE', 'details' => json_decode( $row['details'], true ) ?: array() );
				case 'REVIEW':
				case 'SPAM':
					return array( 'status' => 'QUIET' );
				case 'UNCERTAIN':
					return array( 'status' => 'UNCERTAIN' );
				case 'STARTED':
					return array( 'status' => (int) $row['updated'] + 300 <= $now ? 'UNCERTAIN' : 'BUSY' );
				case 'RUNNING':
					if ( ! empty( json_decode( $row['details'], true )['reviewed_until'] ) ) {
						return array( 'status' => 'QUIET' );
					}
					if ( (int) $row['updated'] + 300 > $now ) {
						return array( 'status' => 'BUSY' );
					}
					break;
				case 'RETRYABLE':
					break;
				default:
					return array( 'status' => 'TEMP_ERROR' );
			}
			$written = $wpdb->update( $table, array( 'status' => 'RUNNING', 'owner' => $owner, 'updated' => $now, 'expires' => 0 ), array( 'id' => $row['id'] ) );
			return 1 === $written
				? array( 'status' => 'RESERVED', 'id' => (int) $row['id'], 'owner' => $owner, 'details' => json_decode( $row['details'], true ) ?: array() )
				: array( 'status' => 'TEMP_ERROR' );
		}
		if ( $standard && '' !== $source ) {
			$times = $wpdb->get_col( $wpdb->prepare(
				"SELECT created FROM $table WHERE kind='attempt' AND form_id=%d AND source_hash=%s AND created>%d AND created<=%d ORDER BY created,id",
				$form_id, $source, $now - 3600, $now
			) );
			if ( $wpdb->last_error ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
			$retry = 0;
			foreach ( array( 300 => 5, 3600 => 15 ) as $window => $limit ) {
				$window_times = array_values( array_filter( $times, static fn( $time ) => (int) $time > $now - $window ) );
				if ( count( $window_times ) >= $limit ) {
					$retry = max( $retry, (int) $window_times[ count( $window_times ) - $limit ] + $window - $now );
				}
			}
			if ( $retry ) {
				return array( 'status' => 'RATE_LIMIT', 'retry_after' => $retry );
			}
			if ( ! self::insert( 'attempt', $form_id, wp_generate_uuid4(), $source, '', '', '', $now, $now + 3600 ) ) {
				return array( 'status' => 'TEMP_ERROR' );
			}
		}
		$id = self::insert( 'receipt', $form_id, $key, $source, $content, 'RUNNING', $owner, $now, 0 );
		return $id ? array( 'status' => 'RESERVED', 'id' => $id, 'owner' => $owner, 'details' => array() ) : array( 'status' => 'TEMP_ERROR' );
	}

	public static function transition( $receipt, $from, $to, $details = array() ) {
		global $wpdb;
		$now = self::clock();
		$ttl = array( 'ACCEPTED' => HOUR_IN_SECONDS, 'SPAM' => HOUR_IN_SECONDS, 'REVIEW' => WEEK_IN_SECONDS, 'RETRYABLE' => DAY_IN_SECONDS );
		$normal_history = 'ACCEPTED' === $to && 0 === ( $details['classification_flag'] ?? null ) && isset( $details['values'] ) && is_array( $details['values'] );
		$expires = ! $normal_history && isset( $ttl[ $to ] ) ? $now + $ttl[ $to ] : 0;
		if ( isset( $details['reviewed_until'] ) && in_array( $to, array( 'RUNNING', 'REVIEW' ), true ) ) {
			$review_expiry = (int) $details['reviewed_until'];
			$expires = $expires ? min( $expires, $review_expiry ) : $review_expiry;
		}
		$json = wp_json_encode( $details );
		if ( ! $now || false === $json ) {
			return false;
		}
		$result = $wpdb->update( self::table(), array(
			'status' => $to,
			'updated' => $now,
			'expires' => $expires,
			'details' => $json,
		), array( 'id' => $receipt['id'], 'owner' => $receipt['owner'], 'status' => $from ) );
		return false !== $result && ( $result || ( $from === $to && self::owns( $receipt, $to ) ) );
	}

	public static function owns( $receipt, $state ) {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table WHERE id=%d AND owner=%s AND status=%s", $receipt['id'], $receipt['owner'], $state
		) );
	}

	public static function log( $form_id, $code, $source, $detail = array() ) {
		if ( ! self::install() ) {
			return;
		}
		$now = self::clock();
		if ( $now ) {
			self::insert( empty( $detail ) ? 'log' : 'detail', $form_id, wp_generate_uuid4(), $source, '', $code, '', $now, $now + 604800, $detail );
		}
	}

	public static function diagnostic_list() {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			"SELECT form_id,status,source_hash,created,details FROM $table WHERE kind IN ('log','detail') AND expires>UNIX_TIMESTAMP() ORDER BY id DESC LIMIT 100",
			ARRAY_A
		);
	}

	public static function uncertain_list() {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( "SELECT id,form_id,updated FROM $table WHERE kind='receipt' AND (status='UNCERTAIN' OR (status='STARTED' AND updated<=UNIX_TIMESTAMP()-300)) ORDER BY updated DESC LIMIT 100", ARRAY_A );
	}

	public static function resolve_uncertain( $id, $accepted ) {
		global $wpdb;
		$table = self::table();
		$status = $accepted ? 'ACCEPTED' : 'SPAM';
		$changed = $wpdb->query( $wpdb->prepare(
			"UPDATE $table SET status=%s,updated=UNIX_TIMESTAMP(),expires=UNIX_TIMESTAMP()+3600,details='[]'
			WHERE id=%d AND kind='receipt' AND (status='UNCERTAIN' OR (status='STARTED' AND updated<=UNIX_TIMESTAMP()-300))",
			$status, $id
		) );
		return 1 === $changed;
	}

	public static function review_page( $requested_page ) {
		global $wpdb;
		$table = self::table();
		$now = self::clock();
		$per_page = 100;
		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM $table WHERE kind='receipt' AND status='REVIEW' AND expires>%d",
			$now
		) );
		if ( ! $now || null === $count ) {
			return null;
		}
		$pages = max( 1, (int) ceil( (int) $count / $per_page ) );
		$page = min( $pages, max( 1, $requested_page ) );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id,form_id,created,details FROM $table WHERE kind='receipt' AND status='REVIEW' AND expires>%d ORDER BY id DESC LIMIT %d OFFSET %d",
			$now, $per_page, ( $page - 1 ) * $per_page
		), ARRAY_A );
		return $wpdb->last_error ? null : array( 'rows' => $rows, 'page' => $page, 'pages' => $pages );
	}

	public static function classify_review( $id, $approve, $reviewer ) {
		global $wpdb;
		$table = self::table();
		$now = self::clock();
		if ( ! $now ) {
			return false;
		}
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT owner,details FROM $table WHERE id=%d AND kind='receipt' AND status='REVIEW' AND expires>UNIX_TIMESTAMP()", $id
		), ARRAY_A );
		if ( ! $row ) {
			return false;
		}
		$details = json_decode( $row['details'], true ) ?: array();
		$details['classification_flag'] = $approve ? 0 : 2;
		$json = wp_json_encode( $details );
		if ( false === $json ) {
			return false;
		}
		$status = $approve ? 'ACCEPTED' : 'SPAM';
		$expires = $approve && isset( $details['values'] ) && is_array( $details['values'] ) ? 0 : $now + HOUR_IN_SECONDS;
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE $table SET status=%s,owner='',updated=UNIX_TIMESTAMP(),expires=%d,details=%s
			WHERE id=%d AND kind='receipt' AND status='REVIEW' AND owner=%s AND expires>UNIX_TIMESTAMP()",
			$status, $expires, $json, $id, $row['owner']
		) );
		return 1 === $updated;
	}

	public static function cleanup() {
		global $wpdb;
		if ( self::SCHEMA !== get_option( 'ybpcxf_spam_schema' ) ) {
			return;
		}
		$table = self::table();
		$wpdb->query( "UPDATE $table SET status='UNCERTAIN',details='[]' WHERE kind='receipt' AND status='STARTED' AND updated<=UNIX_TIMESTAMP()-300 LIMIT 500" );
		$wpdb->query( "UPDATE $table SET status='REVIEW',owner='' WHERE kind='receipt' AND status='RUNNING' AND expires>UNIX_TIMESTAMP() AND updated<=UNIX_TIMESTAMP()-300 LIMIT 500" );
		$wpdb->query( "DELETE FROM $table WHERE expires>0 AND expires<=UNIX_TIMESTAMP() LIMIT 1000" );
	}
}
