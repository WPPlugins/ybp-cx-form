<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Spam_Admin {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ybpcxf_save_spam', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ybpcxf_review_submission', array( __CLASS__, 'review' ) );
		add_action( 'admin_post_ybpcxf_resolve_submission', array( __CLASS__, 'resolve' ) );
	}

	public static function menu() {
		add_options_page( 'Contact X Form スパム対策', 'Contact X Form スパム対策', 'manage_options', 'ybpcxf-spam', array( __CLASS__, 'page' ) );
	}

	private static function post( $name ) {
		return isset( $_POST[$name] ) && is_string( $_POST[$name] ) ? wp_unslash( $_POST[$name] ) : '';
	}

	private static function finish( $success, $form = 0, $review_page = 1 ) {
		$url = add_query_arg( array( 'page' => 'ybpcxf-spam', 'form' => $form, 'saved' => (int) $success, 'review_page' => $review_page ), admin_url( 'options-general.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ybp-cx-form' ), '', 403 );
		}
		check_admin_referer( 'ybpcxf_save_spam' );
		$id = absint( self::post( 'form_id' ) );
		if ( $id ) {
			$form = ybpcxf_get_form( $id );
			if ( ! $form || ! current_user_can( 'edit_post', $id ) ) {
				self::finish( false, $id );
			}
			$rules = self::parse_rules( self::post( 'rules' ), $form );
			if ( null === $rules ) {
				self::finish( false, $id );
			}
			$settings = get_post_meta( $id, '_ybpcxf_settings', true );
			$settings = is_array( $settings ) ? $settings : array();
			$settings['spam_standard_enabled'] = '1' === self::post( 'standard' );
			$settings['spam_rules'] = $rules;
			update_post_meta( $id, '_ybpcxf_settings', $settings );
			self::finish( true, $id );
		}
		$site = self::parse_site( self::post( 'site' ) );
		if ( null !== $site ) {
			update_option( 'ybpcxf_spam_site', $site, false );
		}
		self::finish( null !== $site );
	}

	private static function string_list( $values ) {
		if ( ! is_array( $values ) || array_values( $values ) !== $values ) {
			return false;
		}
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || '' === trim( $value ) || strlen( $value ) > 512 ) {
				return false;
			}
		}
		return true;
	}

	private static function network_valid( $network ) {
		$ip = explode( '/', $network )[0];
		return filter_var( $ip, FILTER_VALIDATE_IP ) && YBPCXF_Spam::in_network( inet_pton( $ip ), $network );
	}

	private static function parse_rules( $json, $form ) {
		$rules = json_decode( $json, true );
		if ( ! is_array( $rules ) || array_diff( array_keys( $rules ), array( 'deny_ips', 'allow_ips', 'deny_email_domains', 'deny_url_domains', 'deny_words', 'body_rules', 'attributes', 'captcha', 'captcha_threshold', 'detailed_log', 'input_constraints' ) ) ) {
			return null;
		}
		foreach ( array( 'deny_ips', 'allow_ips', 'deny_email_domains', 'deny_url_domains', 'deny_words' ) as $key ) {
			if ( isset( $rules[$key] ) && ! self::string_list( $rules[$key] ) ) {
				return null;
			}
		}
		foreach ( array_merge( $rules['deny_ips'] ?? array(), $rules['allow_ips'] ?? array() ) as $network ) {
			if ( ! self::network_valid( $network ) ) {
				return null;
			}
		}
		if ( isset( $_POST['captcha_provider'] ) ) {
			$rules['captcha'] = self::post( 'captcha_provider' );
			$rules['detailed_log'] = '1' === self::post( 'detailed_log' );
		}
		$provider = $rules['captcha'] ?? '';
		$site = YBPCXF_Spam::site_settings();
		if ( ! in_array( $provider, array( '', 'turnstile', 'recaptcha' ), true )
			|| ( $provider && ( empty( $site[$provider]['sitekey'] ) || empty( $site[$provider]['secret'] ) || empty( $site[$provider]['hosts'] ) ) ) ) {
			return null;
		}
		if ( isset( $rules['captcha_threshold'] ) && ( ! is_numeric( $rules['captcha_threshold'] ) || $rules['captcha_threshold'] < 0 || $rules['captcha_threshold'] > 1 ) ) {
			return null;
		}
		$keys = array_column( $form->get_input_fields(), 'key' );
		if ( isset( $rules['input_constraints'] ) && ! is_array( $rules['input_constraints'] ) ) {
			return null;
		}
		foreach ( $rules['input_constraints'] ?? array() as $key => $constraint ) {
			if ( ! in_array( $key, $keys, true ) || ! is_array( $constraint ) || array_diff( array_keys( $constraint ), array( 'format', 'min_length', 'max_length' ) )
				|| ! in_array( $constraint['format'] ?? '', array( '', 'telephone', 'postal', 'postal_3', 'postal_4', 'hiragana', 'katakana', 'kana' ), true ) ) {
				return null;
			}
			foreach ( array( 'min_length', 'max_length' ) as $limit ) {
				if ( isset( $constraint[$limit] ) && ( ! is_int( $constraint[$limit] ) || $constraint[$limit] < 0 ) ) {
					return null;
				}
			}
			if ( ( $constraint['min_length'] ?? 0 ) > ( $constraint['max_length'] ?? PHP_INT_MAX ) ) {
				return null;
			}
		}
		if ( isset( $rules['body_rules'] ) && ! is_array( $rules['body_rules'] ) ) {
			return null;
		}
		foreach ( $rules['body_rules'] ?? array() as $rule ) {
			if ( ! is_array( $rule ) || ! self::string_list( $rule['fields'] ?? false ) || ! $rule['fields'] || array_diff( $rule['fields'], $keys )
				|| ! in_array( $rule['decision'] ?? '', array( 'REVIEW', 'SPAM' ), true ) || empty( $rule['groups'] ) || ! is_array( $rule['groups'] ) ) {
				return null;
			}
			foreach ( $rule['groups'] as $group ) {
				if ( ! $group || ! self::string_list( $group ) ) {
					return null;
				}
			}
		}
		if ( isset( $rules['detailed_log'] ) && ! is_bool( $rules['detailed_log'] ) ) {
			return null;
		}
		if ( ! empty( $rules['attributes'] ) ) {
			if ( ! is_array( $rules['attributes'] ) || empty( $site['network_expires'] ) || $site['network_expires'] <= time() ) {
				return null;
			}
			foreach ( $rules['attributes'] as $key => $entries ) {
				if ( ! in_array( $key, array( 'asn', 'country', 'provider', 'hosting', 'vpn' ), true ) || ! is_array( $entries ) ) {
					return null;
				}
				foreach ( $entries as $value ) {
					if ( in_array( $key, array( 'hosting', 'vpn' ), true ) ? ! is_bool( $value ) : ( 'asn' === $key ? ! is_int( $value ) : ! is_string( $value ) ) ) {
						return null;
					}
				}
			}
		}
		return $rules;
	}

	private static function parse_site( $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || array_diff( array_keys( $data ), array( 'origins', 'proxies', 'turnstile', 'recaptcha', 'networks', 'network_expires' ) ) ) {
			return null;
		}
		foreach ( array( 'origins', 'proxies' ) as $key ) {
			if ( isset( $data[$key] ) && ! self::string_list( $data[$key] ) ) {
				return null;
			}
		}
		foreach ( $data['origins'] ?? array() as $origin ) {
			if ( ! preg_match( '~^https?://(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?$~iD', $origin ) ) {
				return null;
			}
		}
		foreach ( $data['proxies'] ?? array() as $network ) {
			if ( ! self::network_valid( $network ) ) {
				return null;
			}
		}
		$old = YBPCXF_Spam::site_settings();
		foreach ( array( 'turnstile', 'recaptcha' ) as $provider ) {
			$entry = $data[$provider] ?? array();
			if ( ! is_array( $entry ) || ! is_string( $entry['sitekey'] ?? '' ) || ! self::string_list( $entry['hosts'] ?? array() ) ) {
				return null;
			}
			$secret = trim( self::post( $provider . '_secret' ) );
			if ( '1' === self::post( $provider . '_delete' ) ) {
				$secret = '';
			} elseif ( '' === $secret ) {
				$secret = $old[$provider]['secret'] ?? '';
			}
			$data[$provider] = array( 'sitekey' => $entry['sitekey'] ?? '', 'hosts' => array_map( 'strtolower', $entry['hosts'] ?? array() ), 'secret' => $secret );
		}
		if ( ! empty( $data['networks'] ) ) {
			if ( ! is_array( $data['networks'] ) || ! is_int( $data['network_expires'] ?? null ) || $data['network_expires'] <= time() ) {
				return null;
			}
			$seen = array();
			foreach ( $data['networks'] as $row ) {
				if ( ! is_array( $row ) || ! is_string( $row['cidr'] ?? null ) || ! str_contains( $row['cidr'], '/' ) || ! self::network_valid( $row['cidr'] )
					|| ! is_int( $row['asn'] ?? null ) || ! is_string( $row['country'] ?? null ) || ! preg_match( '/^[A-Z]{2}$/D', $row['country'] )
					|| ! is_string( $row['provider'] ?? null ) || ! is_bool( $row['hosting'] ?? null ) || ! is_bool( $row['vpn'] ?? null ) ) {
					return null;
				}
				list( $ip, $length ) = explode( '/', $row['cidr'] );
				$packed = inet_pton( $ip );
				$mask = str_repeat( '1', (int) $length ) . str_repeat( '0', strlen( $packed ) * 8 - (int) $length );
				$network = $packed & pack( 'H*', implode( '', array_map( static fn( $bits ) => dechex( bindec( $bits ) ), str_split( $mask, 4 ) ) ) );
				$key = bin2hex( $network ) . '/' . (int) $length;
				if ( isset( $seen[$key] ) ) {
					return null;
				}
				$seen[$key] = true;
			}
		}
		return $data;
	}

	public static function review() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ybp-cx-form' ), '', 403 );
		}
		$id = absint( self::post( 'receipt' ) );
		check_admin_referer( 'ybpcxf_review_' . $id );
		$action = self::post( 'decision' );
		self::finish( in_array( $action, array( 'approve', 'reject' ), true ) && YBPCXF_Public::review_submission( $id, 'approve' === $action ), absint( self::post( 'form_view' ) ), self::review_page_number( self::post( 'review_page' ) ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$selected = isset( $_GET['form'] ) && is_string( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : 0;
		?><div class="wrap"><h1>Contact X Form スパム対策</h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-info"><p><?php echo esc_html( '1' === $_GET['saved'] ? '処理しました。' : '処理できませんでした。入力値、受付状態、フォーム設定を確認してください。' ); ?></p></div>
		<?php endif; ?>
		<h2>フォーム別設定</h2>
		<form method="get"><input type="hidden" name="page" value="ybpcxf-spam">
		<select name="form"><option value="0">サイト共通設定</option>
		<?php foreach ( get_posts( array( 'post_type' => 'ybpcxf_form', 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'numberposts' => -1 ) ) as $item ) : ?>
			<option value="<?php echo esc_attr( $item->ID ); ?>" <?php selected( $selected, $item->ID ); ?>><?php echo esc_html( $item->post_title ); ?></option>
		<?php endforeach; ?>
		</select> <button class="button">表示</button></form>
		<?php
		$form = $selected ? ybpcxf_get_form( $selected ) : null;
		if ( $form ) {
			self::render_form_config( $form );
		} else {
			self::render_site_config();
		}
		self::render_reviews( $selected );
		self::render_uncertain();
		self::render_diagnostics();
		echo '</div>';
	}

	private static function render_form_config( $form ) {
		$rules = $form->get_settings()['spam_rules'] ?? array();
		$provider = $rules['captcha'] ?? '';
		$detailed = ! empty( $rules['detailed_log'] );
		unset( $rules['captcha'], $rules['detailed_log'] );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $form->get_id() ); ?>">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<p><label><input type="checkbox" name="standard" value="1" <?php checked( YBPCXF_Spam::enabled( $form ) ); ?>> 標準Bot対策</label></p>
			<p><label>CAPTCHA <select name="captcha_provider">
				<option value="">使わない</option>
				<option value="turnstile" <?php selected( $provider, 'turnstile' ); ?>>Turnstile</option>
				<option value="recaptcha" <?php selected( $provider, 'recaptcha' ); ?>>reCAPTCHA v3</option>
			</select></label></p>
			<p><label><input type="checkbox" name="detailed_log" value="1" <?php checked( $detailed ); ?>> 高度な判定結果をログに残す</label></p>
			<label for="ybpcxf-rules">送信元・本文・入力欄の条件（JSON）。設定した条件のみ有効です。</label>
			<p><code>{"input_constraints":{"message":{"max_length":1000}},"deny_ips":["192.0.2.0/24"],"deny_words":["禁止語"],"deny_email_domains":["example.test"],"deny_url_domains":["*.example.test"],"allow_ips":[],"attributes":{"country":["XX"]},"body_rules":[{"fields":["message"],"groups":[["相互リンク","SEO"],["提案"]],"decision":"REVIEW"}]}</code></p>
			<textarea class="large-text code" rows="9" id="ybpcxf-rules" name="rules"><?php echo esc_textarea( wp_json_encode( (object) $rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function render_site_config() {
		$site = YBPCXF_Spam::site_settings();
		unset( $site['turnstile']['secret'], $site['recaptcha']['secret'] );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<label for="ybpcxf-site">許可Origin、信頼プロキシ、CAPTCHAの公開キーとホスト、IP属性表（JSON）</label>
			<p><code>{"origins":[],"proxies":[],"turnstile":{"sitekey":"","hosts":[]},"recaptcha":{"sitekey":"","hosts":[]},"networks":[],"network_expires":0}</code></p>
			<textarea class="large-text code" rows="8" id="ybpcxf-site" name="site"><?php echo esc_textarea( wp_json_encode( (object) $site, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
			<?php foreach ( array( 'turnstile' => 'Turnstile', 'recaptcha' => 'reCAPTCHA v3' ) as $provider => $label ) : ?>
				<p><label><?php echo esc_html( $label ); ?> 秘密鍵
					<input type="password" name="<?php echo esc_attr( $provider . '_secret' ); ?>" autocomplete="new-password"></label>
					<label><input type="checkbox" name="<?php echo esc_attr( $provider . '_delete' ); ?>" value="1"> 保存済みの鍵を削除</label></p>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	public static function resolve() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ybp-cx-form' ), '', 403 );
		}
		$id = absint( self::post( 'receipt' ) );
		check_admin_referer( 'ybpcxf_resolve_' . $id );
		$action = self::post( 'decision' );
		self::finish( in_array( $action, array( 'accepted', 'closed' ), true ) && YBPCXF_Spam_Storage::resolve_uncertain( $id, 'accepted' === $action ) );
	}

	private static function render_uncertain() {
		echo '<h2>受付結果の確認が必要な送信</h2>';
		$rows = YBPCXF_Spam_Storage::install() ? YBPCXF_Spam_Storage::uncertain_list() : array();
		if ( ! $rows ) {
			echo '<p>該当する送信はありません。</p>';
			return;
		}
		echo '<p>受付履歴やメールの記録を確認してから結果を確定してください。この操作でメールは送信されません。</p>';
		foreach ( $rows as $row ) {
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ybpcxf_resolve_submission">
				<input type="hidden" name="receipt" value="<?php echo esc_attr( $row['id'] ); ?>">
				<?php wp_nonce_field( 'ybpcxf_resolve_' . $row['id'] ); ?>
				<p><?php echo esc_html( '#' . $row['id'] . ' / ' . get_the_title( (int) $row['form_id'] ) . ' / ' . wp_date( 'Y-m-d H:i', (int) $row['updated'] ) ); ?>
				<button class="button" name="decision" value="accepted">受付済みとして確定</button>
				<button class="button" name="decision" value="closed">受付を行わず終了</button></p>
			</form>
			<?php
		}
	}

	private static function render_diagnostics() {
		echo '<h2>スパム対策ログ（直近100件）</h2>';
		if ( ! YBPCXF_Spam_Storage::install() ) {
			echo '<p>スパム対策の保存先を作成できませんでした。</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>日時</th><th>フォーム</th><th>理由</th><th>送信元の識別値</th><th>判定結果</th></tr></thead><tbody>';
		foreach ( YBPCXF_Spam_Storage::diagnostic_list() as $row ) {
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i:s', (int) $row['created'] ) ) . '</td><td>' . esc_html( $row['form_id'] )
				. '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( $row['source_hash'] ) . '</td><td>'
				. esc_html( '[]' === $row['details'] ? '' : $row['details'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function review_page_number( $value ) {
		return is_string( $value ) && ctype_digit( $value ) ? max( 1, (int) $value ) : 1;
	}

	private static function render_reviews( $selected ) {
		echo '<h2>管理者確認待ち</h2>';
		$requested = self::review_page_number( $_GET['review_page'] ?? '' );
		$result = YBPCXF_Spam_Storage::install() ? YBPCXF_Spam_Storage::review_page( $requested ) : null;
		if ( null === $result ) {
			echo '<p>確認待ち一覧を取得できませんでした。</p>';
			return;
		}
		$rows = $result['rows'];
		if ( ! $rows ) {
			echo '<p>確認待ちの送信はありません。</p>';
			return;
		}
		foreach ( $rows as $row ) {
			$details = json_decode( $row['details'], true );
			?>
			<details><summary><?php echo esc_html( '#' . $row['id'] . ' / ' . get_the_title( (int) $row['form_id'] ) . ' / ' . wp_date( 'Y-m-d H:i', (int) $row['created'] ) ); ?></summary>
				<p><?php echo esc_html( implode( ', ', $details['rules'] ?? array() ) ); ?></p>
				<pre><?php echo esc_html( wp_json_encode( $details['values'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ybpcxf_review_submission">
					<input type="hidden" name="review_page" value="<?php echo esc_attr( $result['page'] ); ?>">
					<input type="hidden" name="form_view" value="<?php echo esc_attr( $selected ); ?>">
					<input type="hidden" name="receipt" value="<?php echo esc_attr( $row['id'] ); ?>">
					<?php wp_nonce_field( 'ybpcxf_review_' . $row['id'] ); ?>
					<button class="button button-primary" name="decision" value="approve">承認して受付</button>
					<button class="button" name="decision" value="reject">却下</button>
				</form>
			</details>
			<?php
		}
		if ( $result['pages'] > 1 ) {
			$url = add_query_arg( array( 'page' => 'ybpcxf-spam', 'form' => $selected ), admin_url( 'options-general.php' ) );
			echo '<nav aria-label="確認待ち一覧のページ切り替え">';
			if ( $result['page'] > 1 ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'review_page', $result['page'] - 1, $url ) ) . '">前のページ</a> ';
			}
			echo esc_html( $result['page'] . ' / ' . $result['pages'] . ' ページ' );
			if ( $result['page'] < $result['pages'] ) {
				echo ' <a class="button" href="' . esc_url( add_query_arg( 'review_page', $result['page'] + 1, $url ) ) . '">次のページ</a>';
			}
			echo '</nav>';
		}
	}
}
