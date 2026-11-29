<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Request checks and optional decisions shared by both public entry points. */
class YBPCXF_Spam {
	public static function enabled( $form ) {
		return ! empty( $form->get_settings()['spam_standard_enabled'] ?? true );
	}

	private static function origin( $url, $header = false ) {
		if ( ! is_string( $url ) || preg_match( '/[\x00-\x20\x7f,\\\\]/', $url ) ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] )
			|| ( $header && ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		$port = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
	}

	public static function allowed_origin() {
		if ( ! isset( $_SERVER['HTTP_ORIGIN'] ) ) {
			return true;
		}
		$origin = self::origin( wp_unslash( $_SERVER['HTTP_ORIGIN'] ), true );
		$settings = self::site_settings();
		$allowed = array( self::origin( home_url() ), self::origin( site_url() ) );
		foreach ( $settings['origins'] ?? array() as $entry ) {
			$allowed[] = self::origin( $entry, true );
		}
		return null !== $origin && in_array( $origin, $allowed, true );
	}

	private static function binary_ip( $ip ) {
		$packed = is_string( $ip ) && filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		return $packed && strlen( $packed ) === 16 && substr( $packed, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ? substr( $packed, 12 ) : $packed;
	}

	public static function in_network( $binary, $network ) {
		if ( ! $binary || ! is_string( $network ) ) {
			return false;
		}
		$parts = explode( '/', $network );
		$base = self::binary_ip( $parts[0] );
		if ( ! $base || strlen( $base ) !== strlen( $binary ) || count( $parts ) > 2 ) {
			return false;
		}
		$limit = strlen( $base ) * 8;
		$bits = $parts[1] ?? (string) $limit;
		if ( ! ctype_digit( $bits ) || (int) $bits > $limit ) {
			return false;
		}
		$bytes = intdiv( (int) $bits, 8 );
		$rest = (int) $bits % 8;
		if ( substr( $base, 0, $bytes ) !== substr( $binary, 0, $bytes ) ) {
			return false;
		}
		return ! $rest || ( ( ord( $base[$bytes] ) ^ ord( $binary[$bytes] ) ) >> ( 8 - $rest ) ) === 0;
	}

	private static function network_match( $binary, $networks ) {
		foreach ( $networks as $network ) {
			if ( self::in_network( $binary, $network ) ) {
				return true;
			}
		}
		return false;
	}

	public static function source() {
		$address = self::binary_ip( $_SERVER['REMOTE_ADDR'] ?? '' );
		$settings = self::site_settings();
		$trusted = $settings['proxies'] ?? array();
		if ( ! $address || ! self::network_match( $address, $trusted ) ) {
			return $address;
		}
		$header = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
		if ( ! is_string( $header ) || strlen( $header ) > 4096 ) {
			return false;
		}
		$chain = array_map( static fn( $entry ) => self::binary_ip( trim( $entry ) ), explode( ',', $header ) );
		if ( count( $chain ) > 32 || in_array( false, $chain, true ) ) {
			return false;
		}
		foreach ( array_reverse( $chain ) as $candidate ) {
			if ( ! self::network_match( $candidate, $trusted ) ) {
				return $candidate;
			}
		}
		return false;
	}

	public static function source_hash( $source ) {
		return $source ? YBPCXF_Spam_Storage::hash( 'source', $source ) : '';
	}

	public static function bot_signal( $form, $raw, $milliseconds ) {
		if ( ! is_string( $milliseconds ) || ! preg_match( '/^[0-9]{1,3}$/D', $milliseconds ) || (int) $milliseconds >= 800 ) {
			return false;
		}
		$known = array_column( $form->get_input_fields(), 'key' );
		$extensions = apply_filters( 'ybpcxf_spam_extension_fields', array(), $form );
		if ( is_array( $extensions ) ) {
			$known = array_merge( $known, $extensions );
		}
		foreach ( $raw as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9]{15}$/D', $key ) && ! in_array( $key, $known, true )
				&& is_string( $value ) && trim( $value ) !== '' ) {
				return true;
			}
		}
		return false;
	}

	public static function content_hash( $values, $form = null ) {
		if ( $form ) {
			$values = array_intersect_key( $values, array_flip( array_column( $form->get_input_fields(), 'key' ) ) );
			foreach ( $form->get_input_fields() as $field ) {
				$key = $field['key'];
				if ( 'checkboxes' === $field['type'] && isset( $values[$key] ) && is_array( $values[$key] ) ) {
					sort( $values[$key], SORT_STRING );
				}
			}
		}
		ksort( $values, SORT_STRING );
		array_walk_recursive( $values, static function ( &$value ) {
			if ( is_string( $value ) ) {
				$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
			}
		} );
		$json = wp_json_encode( $values );
		return false === $json ? false : YBPCXF_Spam_Storage::hash( 'content', $json );
	}

	public static function site_settings() {
		$value = get_option( 'ybpcxf_spam_site', array() );
		return is_array( $value ) ? $value : array();
	}

	private static function fold( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	private static function domain( $value ) {
		$value = rtrim( self::fold( $value ), '.' );
		if ( function_exists( 'idn_to_ascii' ) ) {
			$value = idn_to_ascii( $value ) ?: '';
		}
		return $value;
	}

	private static function domain_matches( $host, $rules ) {
		foreach ( $rules as $rule ) {
			$subdomains = str_starts_with( $rule, '*.' );
			$allowed = self::domain( $subdomains ? substr( $rule, 2 ) : $rule );
			if ( '' !== $allowed && ( $host === $allowed || ( $subdomains && str_ends_with( $host, '.' . $allowed ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function captcha_provider( $form ) {
		$provider = $form->get_settings()['spam_rules']['captcha'] ?? '';
		return in_array( $provider, array( 'turnstile', 'recaptcha' ), true ) ? $provider : '';
	}

	public static function evaluate( $form, $values, $source, $token, &$trace = null ) {
		$trace = array();
		$rules = $form->get_settings()['spam_rules'] ?? array();
		if ( self::network_match( $source, $rules['deny_ips'] ?? array() ) ) {
			$trace[] = 'deny_ips';
			return 'SPAM';
		}
		if ( self::network_match( $source, $rules['allow_ips'] ?? array() ) ) {
			$trace[] = 'allow_ips';
			return 'PASS';
		}
		$result = self::local_rules( $form, $values, $source, $rules, $trace );
		$provider = self::captcha_provider( $form );
		if ( 'SPAM' === $result || ! $provider ) {
			return $result;
		}
		$captcha = self::verify_captcha( $provider, $token, $rules );
		$trace[] = $provider . '_' . strtolower( $captcha );
		return 'PASS' === $captcha ? $result : $captcha;
	}

	private static function local_rules( $form, $values, $source, $rules, &$trace ) {
		$result = 'PASS';
		$attributes = $rules['attributes'] ?? array();
		if ( $attributes ) {
			$info = self::network_attributes( $source );
			if ( ! $info ) {
				$trace[] = 'attributes_unavailable';
				$result = 'REVIEW';
			} else {
				foreach ( $attributes as $field => $blocked ) {
					if ( in_array( $info[$field] ?? null, $blocked, true ) ) {
						$trace[] = 'attribute_' . $field;
						return 'SPAM';
					}
				}
			}
		}
		$text = array();
		foreach ( $form->get_input_fields() as $field ) {
			$value = $values[$field['key']] ?? '';
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}
			$type = $field['type'];
			if ( 'email' === $type && str_contains( $value, '@' ) && self::domain_matches( self::domain( substr( strrchr( $value, '@' ), 1 ) ), $rules['deny_email_domains'] ?? array() ) ) {
				$trace[] = 'deny_email_domains';
				return 'SPAM';
			}
			if ( in_array( $type, array( 'text', 'textarea', 'url' ), true ) ) {
				$text[$field['key']] = self::fold( $value );
				if ( ! empty( $rules['deny_url_domains'] ) && preg_match_all( '~https?://[^\s<>"\']+~iu', $value, $matches ) ) {
					foreach ( $matches[0] as $url ) {
						$host = wp_parse_url( $url, PHP_URL_HOST );
						if ( is_string( $host ) && self::domain_matches( self::domain( $host ), $rules['deny_url_domains'] ) ) {
							$trace[] = 'deny_url_domains';
							return 'SPAM';
						}
					}
				}
			}
		}
		foreach ( $rules['deny_words'] ?? array() as $word ) {
			foreach ( $text as $value ) {
				if ( str_contains( $value, self::fold( $word ) ) ) {
					$trace[] = 'deny_words';
					return 'SPAM';
				}
			}
		}
		if ( self::sales_match( $text, $rules ) ) {
			$result = 'REVIEW';
			$trace[] = 'sales_review';
		}
		foreach ( $rules['body_rules'] ?? array() as $rule_id => $rule ) {
			$fields = array_intersect_key( $text, array_flip( $rule['fields'] ) );
			$matched = true;
			foreach ( $rule['groups'] as $group ) {
				$found = false;
				foreach ( $group as $word ) {
					foreach ( $fields as $value ) {
						if ( str_contains( $value, self::fold( $word ) ) ) {
							$found = true;
							break 2;
						}
					}
				}
				if ( ! $found ) {
					$matched = false;
					break;
				}
			}
			if ( $matched ) {
				$trace[] = 'body_rule_' . (int) $rule_id;
				if ( 'SPAM' === $rule['decision'] ) {
					return 'SPAM';
				}
				$result = 'REVIEW';
			}
		}
		return $result;
	}

	public static function sales_enabled( $rules ) {
		return ! empty( $rules['sales_review'] );
	}

	public static function common_sales_terms() {
		$stored = get_option( 'ybpcxf_sales_terms', array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'offers' => $stored['sales_offers'] ?? array(
				'ご提案', 'ご案内', 'ご紹介させて', '営業のご連絡', 'お問い合わせさせて',
				'お打ち合わせ', 'お取引のご相談', 'しませんか', 'いただけませんか', 'ご検討いただけ',
			),
			'words'  => $stored['sales_words'] ?? array(),
			'topics' => $stored['sales_topics'] ?? array(
				'SEO対策', 'MEO対策', '集客支援', '営業代行', '広告運用', '相互リンク',
				'被リンク', 'ウェブ制作', 'Web制作', 'ホームページ制作', '掲載のご依頼',
				'業務提携', '弊社サイト', '弊社サービス', '貴サイトへの掲載',
			),
		);
	}

	public static function sales_uses_common( $rules ) {
		return ! array_key_exists( 'sales_use_common', $rules ) || ! empty( $rules['sales_use_common'] );
	}

	public static function sales_terms( $rules ) {
		$common = self::sales_uses_common( $rules ) ? self::common_sales_terms() : array();
		$terms = array();
		foreach ( array( 'offers', 'topics', 'words' ) as $group ) {
			$terms[$group] = array_values( array_unique( array_merge( $common[$group] ?? array(), $rules['sales_' . $group] ?? array() ) ) );
		}
		return $terms;
	}

	private static function contains_sales_term( $text, $terms ) {
		foreach ( $terms as $term ) {
			if ( '' !== $term && str_contains( $text, self::fold( $term ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function sales_match( $values, $rules ) {
		if ( ! self::sales_enabled( $rules ) ) {
			return false;
		}
		$terms = self::sales_terms( $rules );
		foreach ( $values as $value ) {
			$text = self::fold( $value );
			if ( self::contains_sales_term( $text, $terms['words'] )
				|| ( self::contains_sales_term( $text, $terms['offers'] ) && self::contains_sales_term( $text, $terms['topics'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function network_attributes( $source ) {
		$data = self::site_settings();
		if ( empty( $data['network_expires'] ) || $data['network_expires'] <= time() ) {
			return null;
		}
		$best = -1;
		$match = null;
		foreach ( $data['networks'] ?? array() as $row ) {
			$parts = explode( '/', $row['cidr'] );
			$bits = (int) $parts[1];
			if ( $bits > $best && self::in_network( $source, $row['cidr'] ) ) {
				$best = $bits;
				$match = $row;
			}
		}
		return $match;
	}

	private static function verify_captcha( $provider, $token, $rules ) {
		$site = self::site_settings()[ $provider ] ?? array();
		if ( empty( $site['secret'] ) || empty( $site['hosts'] ) ) {
			return 'TEMP_ERROR';
		}
		if ( ! is_string( $token ) || '' === $token || strlen( $token ) > 2048 ) {
			return 'CAPTCHA_REQUIRED';
		}
		$turnstile = 'turnstile' === $provider;
		$endpoint = $turnstile ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' : 'https://www.google.com/recaptcha/api/siteverify';
		$body = array( 'secret' => $site['secret'], 'response' => $token );
		if ( $turnstile ) {
			$body['idempotency_key'] = wp_generate_uuid4();
		}
		$response = wp_remote_post( $endpoint, array( 'timeout' => 5, 'redirection' => 0, 'body' => $body ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return 'TEMP_ERROR';
		}
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $result ) || ! is_bool( $result['success'] ?? null ) ) {
			return 'TEMP_ERROR';
		}
		$codes = $result['error-codes'] ?? array();
		if ( ! is_array( $codes ) || array_diff( $codes, array( 'missing-input-response', 'invalid-input-response', 'timeout-or-duplicate' ) ) ) {
			return 'TEMP_ERROR';
		}
		if ( ! $result['success'] ) {
			return 'CAPTCHA_REQUIRED';
		}
		$host = $result['hostname'] ?? '';
		if ( ! is_string( $host ) || ! in_array( self::domain( $host ), $site['hosts'], true ) || 'ybpcxf_send' !== ( $result['action'] ?? '' ) ) {
			return 'SPAM';
		}
		$timestamp = $result['challenge_ts'] ?? null;
		$issued = is_string( $timestamp ) ? strtotime( $timestamp ) : false;
		if ( ! $issued || $issued > time() + 30 ) {
			return 'TEMP_ERROR';
		}
		if ( time() - $issued >= ( $turnstile ? 300 : 120 ) ) {
			return 'CAPTCHA_REQUIRED';
		}
		if ( ! $turnstile ) {
			$score = $result['score'] ?? null;
			if ( ( ! is_int( $score ) && ! is_float( $score ) ) || $score < 0 || $score > 1 ) {
				return 'TEMP_ERROR';
			}
			return $score < ( $rules['captcha_threshold'] ?? 0.5 ) ? 'REVIEW' : 'PASS';
		}
		return 'PASS';
	}
}
