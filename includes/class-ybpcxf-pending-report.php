<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class YBPCXF_Pending_Report {
	const CRON = 'ybpcxf_pending_daily_digest';

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ybpcxf_spam';
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule' ), 25 );
		add_action( self::CRON, array( __CLASS__, 'digest' ), 10, 2 );
		add_action( 'admin_post_ybpcxf_digest_settings', array( __CLASS__, 'save_digest_settings' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'ybpcxf-spam' ), $args ), admin_url( 'options-general.php' ) );
	}

	const SETTING = 'ybpcxf_pending_report_settings';
	const NEXT = 'ybpcxf_pending_report_next';
	const LOG_PREFIX = 'ybpcxf_pending_report_log_';

	private static function record_schedule( $state, $at ) {
		$key = 'ybpcxf_pending_digest_schedule';
		$value = array( 'state' => $state, 'at' => $at );
		if ( get_option( $key ) !== $value ) { update_option( $key, $value, false ); }
	}

	private static function record_digest( $state, $count = null ) {
		update_option( 'ybpcxf_pending_digest_last', array(
			'state' => $state,
			'at'    => time(),
			'count' => $count,
		), false );
	}

	private static function render_digest_state() {
		$reservation = get_option( 'ybpcxf_pending_digest_schedule' );
		$last = get_option( 'ybpcxf_pending_digest_last' );
		$events = array(
			'running' => '通知処理を開始しました。',
			'query_failed' => '保留中の問い合わせを取得できませんでした。',
			'empty' => '保留中の問い合わせがないため、通知は送信していません。',
			'invalid_admin' => 'サイト管理者のメールアドレスが無効なため、通知は送信していません。',
			'lock_failed' => '重複防止の確認ができず、通知は送信していません。',
			'mail_failed' => '通知をメール送信処理に渡せませんでした。',
			'mail_accepted' => '通知をメール送信処理に渡しました。受信箱への到着は確認していません。',
			'mail_unknown' => '通知の送信結果が不明です。重複を避けるため、再送していません。',
		);
		$next = is_array( $reservation ) && isset( $reservation['at'] ) ? (int) $reservation['at'] : 0;
		$next_text = '予約の記録はありません。';
		if ( $next ) {
			$next_text = 'schedule_failed' === $reservation['state'] ? '予約失敗：' : ( $next <= time() ? '実行予定時刻を過ぎています：' : '次回の実行予定：' );
			$next_text .= wp_date( 'Y/m/d H:i T', $next );
		}
		$last_text = 'まだ実行記録がありません。';
		if ( is_array( $last ) && isset( $last['state'], $last['at'], $events[$last['state']] ) ) {
			$last_text = wp_date( 'Y/m/d H:i T', (int) $last['at'] ) . '　' . $events[$last['state']];
			if ( isset( $last['count'] ) ) { $last_text .= ' 保留 ' . (int) $last['count'] . ' 件。'; }
		}
		echo '<section aria-label="保留通知の記録"><h2>保留通知の記録</h2><p>' . esc_html( $next_text ) . '</p><p>' . esc_html( $last_text ) . '</p></section>';
	}

	public static function digest_settings() {
		$value = get_option( self::SETTING, array() );
		$value = is_array( $value ) ? $value : array();
		$hour = $value['hour'] ?? 23;
		return array( 'hour' => ( is_int( $hour ) || is_string( $hour ) ) && ctype_digit( (string) $hour ) && (int) $hour <= 23 ? (int) $hour : 23,
			'skip_empty' => ! empty( $value['skip_empty'] ) );
	}

	public static function save_digest_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( '保存する権限がありません。', '', 403 ); }
		check_admin_referer( 'ybpcxf_digest_settings' );
		$hour = $_POST['hour'] ?? null;
		if ( ! is_string( $hour ) || ! preg_match( '/^(?:[0-9]|1[0-9]|2[0-3])$/D', $hour ) ) {
			wp_die( '時刻は0〜23時から選んでください。', '', 400 );
		}
		update_option( self::SETTING, array( 'hour' => (int) $hour, 'skip_empty' => '1' === ( $_POST['skip_empty'] ?? '' ) ), false );
		$cleared = wp_unschedule_hook( self::CRON, true );
		delete_option( self::NEXT );
		$scheduled = self::schedule();
		wp_safe_redirect( self::url( array( 'report_saved' => is_wp_error( $cleared ) || false === $cleared || is_wp_error( $scheduled ) || false === $scheduled ? '0' : '1' ) ) );
		exit;
	}

	public static function render_digest_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		global $wpdb;
		$settings = self::digest_settings();
		echo '<section><h2>保留レポート</h2>';
		$next = get_option( 'ybpcxf_pending_digest_schedule' );
		if ( is_array( $next ) && ! empty( $next['at'] ) ) {
			$label = 'schedule_failed' === $next['state'] ? '予約に失敗した日時：' : ( (int) $next['at'] <= time() ? '実行予定日時を過ぎています：' : '次回の実行予定：' );
			echo '<p>' . esc_html( $label . wp_date( 'Y/m/d H:i T', (int) $next['at'] ) ) . '</p>';
		}
		if ( isset( $_GET['report_saved'] ) ) {
			echo '1' === $_GET['report_saved'] ? '<p>設定を保存しました。</p>' : '<p>設定は保存しましたが、次回の実行時刻を登録できませんでした。</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ybpcxf_digest_settings">';
		wp_nonce_field( 'ybpcxf_digest_settings' );
		echo '<p><label for="ybpcxf-report-hour">送信時刻（サイトのタイムゾーン）</label> <select id="ybpcxf-report-hour" name="hour">';
		for ( $h = 0; $h < 24; $h++ ) { printf( '<option value="%d"%s>%02d:00</option>', $h, selected( $settings['hour'], $h, false ), $h ); }
		echo '</select></p><p><label><input type="checkbox" name="skip_empty" value="1"' . checked( $settings['skip_empty'], true, false ) . '> 保留が0件ならレポートを送らない</label></p>';
		submit_button( '設定を保存' );
		echo '</form><h3>レポート実行履歴</h3><p>「メールシステムに渡しました」は、受信先に届いたことを示すものではありません。最新50件を表示します。</p>';
		$records = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 50", $wpdb->esc_like( self::LOG_PREFIX ) . '%' ) );
		$labels = array( 'skipped_empty' => '保留0件のため送信しませんでした', 'handed_off' => 'メールシステムに渡しました', 'mail_failed' => '送信処理に失敗', 'invalid_recipient' => '宛先が無効', 'query_failed' => '保留件数の取得に失敗', 'duplicate' => '同日の重複を防止', 'obsolete' => '設定変更前の実行を省略', 'stale' => '予定日を過ぎたため送信しませんでした', 'started' => '実行中または処理中断' );
		echo '<table class="widefat striped"><thead><tr><th>実行日時</th><th>宛先</th><th>対象件数</th><th>結果</th></tr></thead><tbody>';
		foreach ( $records as $json ) {
			$r = json_decode( $json, true );
			if ( ! is_array( $r ) || ! isset( $r['at'], $r['status'] ) ) { continue; }
			echo '<tr><td>' . esc_html( wp_date( 'Y/m/d H:i:s', $r['at'] ) ) . '</td><td>' . esc_html( $r['to'] ?: '未設定' ) . '</td><td>' . esc_html( (string) ( $r['count'] ?? '不明' ) ) . '</td><td>' . esc_html( $labels[$r['status']] ?? '不明' ) . '</td></tr>';
		}
		if ( ! $records ) { echo '<tr><td colspan="4">この設定での実行履歴はありません。</td></tr>'; }
		echo '</tbody></table></section>';
		if ( ! $records ) { self::render_digest_state(); }
	}

	public static function next_digest_at( DateTimeImmutable $now, $hour ) {
		$next = $now->setTime( $hour, 0 );
		return $next <= $now ? $next->modify( '+1 day' )->setTime( $hour, 0 ) : $next;
	}

	public static function schedule() {
		$hour = self::digest_settings()['hour'];
		$previous = (int) get_option( self::NEXT, 0 );
		if ( $previous && wp_next_scheduled( self::CRON, array( $hour, $previous ) ) ) { self::record_schedule( 'scheduled', $previous ); return true; }
		$next = self::next_digest_at( new DateTimeImmutable( 'now', wp_timezone() ), $hour )->getTimestamp();
		$result = wp_schedule_single_event( $next, self::CRON, array( $hour, $next ), true );
		if ( true === $result ) { update_option( self::NEXT, $next, false ); }
		self::record_schedule( true === $result ? 'scheduled' : 'schedule_failed', $next );
		return $result;
	}

	public static function digest( $scheduled_hour = null, $scheduled_at = null ) {
		global $wpdb;
		$settings = self::digest_settings();
		self::schedule();
		$t = self::table();
		$rows = $wpdb->get_results( "SELECT id,form_id,created FROM $t WHERE kind='receipt' AND status='REVIEW' AND expires>UNIX_TIMESTAMP() ORDER BY created,id", ARRAY_A );
		$query_failed = '' !== $wpdb->last_error;
		$to = sanitize_email( get_option( 'admin_email' ) );
		$record = array( 'at' => time(), 'to' => $to, 'count' => $query_failed ? null : count( $rows ?: array() ), 'status' => 'started' );
		$log = self::LOG_PREFIX . wp_generate_uuid4();
		if ( ! add_option( $log, wp_json_encode( $record ), '', false ) ) { return; }
		$finish = static function ( $status ) use ( $log, $record ) {
			$record['status'] = $status;
			update_option( $log, wp_json_encode( $record ), false );
		};
		if ( ( $scheduled_hour ?? 23 ) !== $settings['hour'] ) { $finish( 'obsolete' ); return; }
		if ( null === $record['count'] ) { $finish( 'query_failed' ); return; }
		$day = wp_date( 'Y-m-d' );
		if ( $scheduled_at && wp_date( 'Y-m-d', (int) $scheduled_at ) !== $day ) { $finish( 'stale' ); return; }
		if ( null === $scheduled_hour && '23' !== wp_date( 'H' ) ) { $finish( 'stale' ); return; }
		$lock = 'ybpcxf_pending_digest_' . $day;
		if ( ! add_option( $lock, 1, '', false ) ) { $finish( 'duplicate' ); return; }
		delete_option( 'ybpcxf_pending_digest_' . ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-2 days' )->format( 'Y-m-d' ) );
		if ( 0 === $record['count'] && $settings['skip_empty'] ) { $finish( 'skipped_empty' ); return; }
		if ( ! is_email( $to ) ) { $finish( 'invalid_recipient' ); delete_option( $lock ); return; }
		$body = array( '現在、保留中の問い合わせが ' . count( $rows ) . ' 件あります。', self::url(), '' );
		foreach ( $rows as $row ) {
			$body[] = '#' . (int) $row['id'] . ' | ' . wp_date( 'Y/m/d H:i', (int) $row['created'] ) . ' | ' . sanitize_text_field( get_the_title( (int) $row['form_id'] ) );
		}
		try {
			$sent = wp_mail( $to, '【YBP CX Form】保留中の問い合わせ一覧', implode( "\n", $body ) );
		} catch ( Throwable $error ) {
			// Unknown handoff outcome: retain lock to avoid a duplicate delivery.
			$finish( 'mail_failed' );
			return;
		}
		$finish( $sent ? 'handed_off' : 'mail_failed' );
		if ( ! $sent ) { delete_option( $lock ); }
	}
}
