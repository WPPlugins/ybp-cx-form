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
		self::finish( null !== $site && YBPCXF_Spam::site_settings() === $site );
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
			$entry = $data[$provider] ?? ( $old[$provider] ?? array() );
			if ( isset( $_POST[$provider . '_sitekey'], $_POST[$provider . '_hosts'] ) ) {
				if ( ! is_string( $_POST[$provider . '_sitekey'] ) || ! is_string( $_POST[$provider . '_hosts'] ) ) {
					return null;
				}
				$hosts = preg_split( '/\R/u', trim( self::post( $provider . '_hosts' ) ), -1, PREG_SPLIT_NO_EMPTY );
				if ( false === $hosts ) {
					return null;
				}
				$hosts = array_values( array_unique( array_filter( array_map( 'trim', $hosts ), 'strlen' ) ) );
				foreach ( $hosts as $host ) {
					if ( ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
						return null;
					}
				}
				$entry = array( 'sitekey' => trim( self::post( $provider . '_sitekey' ) ), 'hosts' => $hosts );
			}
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
		<details>
			<summary>どこから設定するか</summary>
			<ul>
				<li><strong>標準Bot対策だけ使う</strong>場合は、対象フォームを選んで「表示」を押し、「標準Bot対策」が有効か確認します。CAPTCHAは「使わない」のままで構いません。</li>
				<li><strong>CAPTCHAを追加する</strong>場合は、サイト共通設定で使用するサービスのキーとホストを保存してから、対象フォームで同じサービスを選んで保存します。1フォームにつき1サービスを選びます。</li>
				<li><strong>送信元や本文で条件を追加する</strong>場合は、対象フォームのルール欄を使います。別サイトからの送信を許可する場合やリバースプロキシを使う場合は、サイト共通設定の「ネットワークの詳細設定」を開きます。</li>
				<li><strong>送信結果を調べる</strong>場合は、このページの「管理者確認待ち」「受付結果の確認が必要な送信」「スパム対策ログ」を見ます。</li>
			</ul>
		</details>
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
			<p class="description">標準Bot対策では、ダミー欄と送信の速さによる判定、送信元の確認、連続送信の制限、同じ内容の重複判定を行います。最初から有効で、外部サービスの登録は不要です。</p>
			<details>
				<summary>標準Bot対策の判定と送信結果</summary>
				<ul>
					<li>同じフォームに同じ送信元から送信できる回数は、5分に5回、1時間に15回までです。上限に達すると、送信画面に再試行までの秒数が表示されます。共有回線では複数の利用者が同じ送信元になる場合があります。</li>
					<li>同じフォームへ同じ送信元から同じ内容が10分以内に再送された場合は、重複受付を防ぎます。テストを続けるときは本文を変えてください。</li>
					<li>送信元サイトがフォームのサイトと異なる場合は、サイト共通設定で許可したオリジンかを確認します。同じサイトで使う場合は通常、追加設定は不要です。</li>
					<li>明確なスパムやBotには送信完了を表示します。管理者へのメール、自動返信、Customer登録、確認待ちへの記録は行いません。判断が曖昧な送信は「管理者確認待ち」で確認できます。</li>
				</ul>
			</details>
			<p>サイトキーと秘密キーを登録する場合は、上の一覧から「サイト共通設定」を選んでください。</p>
			<p><label>CAPTCHA <select name="captcha_provider">
				<option value="">使わない</option>
				<option value="turnstile" <?php selected( $provider, 'turnstile' ); ?>>Turnstile</option>
				<option value="recaptcha" <?php selected( $provider, 'recaptcha' ); ?>>reCAPTCHA v3</option>
			</select></label></p>
			<p><label><input type="checkbox" name="detailed_log" value="1" <?php checked( $detailed ); ?>> 高度な判定結果をログに残す</label></p>
			<p class="description">「高度な判定結果をログに残す」を有効にすると、このフォームで判定に使ったルールと結果が下のログに表示されます。</p>
			<details>
				<summary>送信元・本文・入力欄のルールの書き方</summary>
				<p>使う項目だけを下のJSON欄に入れて保存します。追加ルールが不要なら <code>{}</code> にします。下の例は必要な部分だけ使ってください。</p>
				<dl>
					<dt><code>deny_ips</code> / <code>allow_ips</code></dt>
					<dd>拒否／許可するIPアドレスや範囲。例 <code>"deny_ips": ["192.0.2.10", "198.51.100.0/24"]</code>。両方に該当する場合は拒否が優先されます。</dd>
					<dt><code>deny_words</code></dt>
					<dd>入力に含まれていたらスパム扱いにする語句。例 <code>"deny_words": ["禁止語"]</code>。</dd>
					<dt><code>deny_email_domains</code> / <code>deny_url_domains</code></dt>
					<dd>メールアドレスやURLの拒否対象ドメイン。例 <code>["example.com", "*.example.net"]</code>。先頭に <code>*.</code> を付けた指定はサブドメインにも適用します。</dd>
					<dt><code>body_rules</code></dt>
					<dd><code>fields</code> に対象の入力欄のキー、<code>groups</code> に語句を設定します。すべてのグループでそれぞれ1語以上が見つかれば該当します。<code>decision</code> は確認待ちにする <code>REVIEW</code>、またはスパム扱いにする <code>SPAM</code> です。</dd>
					<dt><code>input_constraints</code></dt>
					<dd>入力欄のキーごとに、<code>min_length</code> と <code>max_length</code> で文字数を指定できます。<code>format</code> は電話番号 <code>telephone</code>、郵便番号 <code>postal</code>（分割欄は <code>postal_3</code> と <code>postal_4</code>）、ひらがな <code>hiragana</code>、カタカナ <code>katakana</code>、両方 <code>kana</code> です。</dd>
					<dt><code>attributes</code></dt>
					<dd>IP属性で拒否する場合に使います。先にサイト共通設定へ有効なIP属性表を登録します。指定できる項目は <code>asn</code>（整数）、<code>country</code>（国コード）、<code>provider</code>（事業者名）、<code>hosting</code> と <code>vpn</code>（<code>true</code> または <code>false</code>）です。例 <code>"attributes": {"vpn": [true]}</code>。</dd>
					<dt><code>captcha_threshold</code></dt>
					<dd>reCAPTCHA v3の判定基準です。0から1までで指定し、初期値は0.5です。スコアが基準を下回る送信は確認待ちになります。</dd>
				</dl>
				<h4>例1　特定のドメインや語句を拒否する</h4>
				<pre><code>{
  "deny_email_domains": ["example.net"],
  "deny_url_domains": ["*.example.org"],
  "deny_words": ["見本の拒否語"]
}</code></pre>
				<p>例の値は実際に拒否したいものへ変えてください。よく使われる語句を登録すると、通常の問い合わせも止まることがあります。</p>
				<h4>例2　語句の組み合わせで確認待ちにする</h4>
				<pre><code>{
  "body_rules": [
    {
      "fields": ["message"],
      "groups": [["相互リンク", "SEO"], ["ご提案", "ご案内"]],
      "decision": "REVIEW"
    }
  ]
}</code></pre>
				<p>この例では、対象欄に前のグループから1語と、後ろのグループから1語が含まれた場合に確認待ちになります。<code>message</code> は下にある実際の入力欄のキーに置き換えてください。</p>
				<h4>例3　入力欄の文字数と形式を指定する</h4>
				<pre><code>{
  "input_constraints": {
    "message": {"min_length": 5, "max_length": 1000},
    "phone": {"format": "telephone"}
  }
}</code></pre>
				<p>例のキーはフォームにあるものへ置き換え、使わない欄は削除します。空欄を禁止するには、フォーム編集画面でその欄を必須に設定します。</p>
				<p>すでにルールがある場合は、例の項目を既存の <code>{ }</code> の中に追加し、項目同士をカンマで区切ります。最後の項目の後ろにカンマを置かず、項目名と文字列は半角の二重引用符で囲みます。</p>
				<p>許可IPは高度な判定を通過させます。標準Bot対策、入力チェック、連続送信の制限は引き続き適用されます。拒否IPにも該当する場合は拒否が優先されます。</p>
				<p>このフォームで指定できる入力欄のキー：<code><?php echo esc_html( implode( ', ', array_column( $form->get_input_fields(), 'key' ) ) ); ?></code></p>
			</details>
			<label for="ybpcxf-rules">送信元・本文・入力欄の条件（JSON）。設定した条件のみ有効です。</label>
			<p><code>{"input_constraints":{"message":{"max_length":1000}},"deny_ips":["192.0.2.0/24"],"deny_words":["禁止語"],"deny_email_domains":["example.test"],"deny_url_domains":["*.example.test"],"allow_ips":[],"attributes":{"country":["XX"]},"body_rules":[{"fields":["message"],"groups":[["相互リンク","SEO"],["提案"]],"decision":"REVIEW"}]}</code></p>
			<textarea class="large-text code" rows="9" id="ybpcxf-rules" name="rules"><?php echo esc_textarea( wp_json_encode( (object) $rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function render_site_config() {
		$site = YBPCXF_Spam::site_settings();
		$network = array_diff_key( $site, array( 'turnstile' => true, 'recaptcha' => true ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<h3>CAPTCHAを設定する</h3>
			<ol>
				<li>使うサービスで発行したサイトキーと秘密キーを入力します。</li>
				<li>フォームを表示するホスト名を入力し、下の「共通設定を保存」を押します。</li>
				<li>上の一覧で対象フォームを選び、「表示」を押します。CAPTCHAで同じサービスを選んで保存し、公開フォームから試しに送信します。</li>
			</ol>
			<?php foreach ( array( 'turnstile' => 'Turnstile', 'recaptcha' => 'reCAPTCHA v3' ) as $provider => $label ) : ?>
				<?php $entry = $site[$provider] ?? array(); ?>
				<fieldset>
					<legend><strong><?php echo esc_html( $label ); ?></strong></legend>
					<?php if ( 'turnstile' === $provider ) : ?>
						<p><a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener noreferrer">CloudflareでTurnstileを設定（別タブ）</a> → 「Add widget」でフォームを表示するホスト名を登録し、モードは「Managed」を選んで作成します。発行された2つのキーを下に入力します。</p>
						<p class="description"><a href="https://developers.cloudflare.com/turnstile/get-started/widget-management/dashboard/" target="_blank" rel="noopener noreferrer">公式の設定手順（別タブ）</a></p>
					<?php else : ?>
						<p><a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer">GoogleでreCAPTCHAを登録（別タブ）</a> → スコアベース（v3）を選び、フォームを表示するドメインを登録します。発行された2つのキーを下に入力します。</p>
						<p class="description"><a href="https://developers.google.com/recaptcha/docs/v3" target="_blank" rel="noopener noreferrer">公式の設定手順（別タブ）</a></p>
					<?php endif; ?>
					<p><label>サイトキー（公開キー）<br>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $provider . '_sitekey' ); ?>" value="<?php echo esc_attr( $entry['sitekey'] ?? '' ); ?>" spellcheck="false"></label></p>
					<p><label>秘密キー<br>
						<input type="password" class="regular-text" name="<?php echo esc_attr( $provider . '_secret' ); ?>" autocomplete="new-password"></label>
						<strong><?php echo empty( $entry['secret'] ) ? '未設定' : '設定済み'; ?></strong></p>
					<?php if ( ! empty( $entry['secret'] ) ) : ?>
						<p class="description">変更しない場合は空欄のまま保存してください。</p>
						<p><label><input type="checkbox" name="<?php echo esc_attr( $provider . '_delete' ); ?>" value="1"> 保存済みの秘密キーを削除</label></p>
					<?php endif; ?>
					<p><label>許可ホスト名（1行に1件）<br>
						<textarea class="regular-text" rows="3" name="<?php echo esc_attr( $provider . '_hosts' ); ?>" placeholder="example.com"><?php echo esc_textarea( implode( "\n", $entry['hosts'] ?? array() ) ); ?></textarea></label></p>
					<p class="description">https:// やページのパスを付けず、example.com のように入力します。</p>
				</fieldset>
			<?php endforeach; ?>
			<details>
				<summary>CAPTCHAを有効にした後の確認と、うまくいかないとき</summary>
				<ol>
					<li>サイト共通設定を保存して開き直し、サイトキーと許可ホスト名が残り、秘密キーが「設定済み」になっているか確認します。この表示はキーの保存状況を示します。</li>
					<li>対象フォームを選び、CAPTCHAでサービスを選んで保存します。画面を開き直して選択が保存されているか確認します。</li>
					<li>公開フォームを開き、普段の利用者と同じように送信します。完了画面に加え、管理者メールやCustomerの受付状況も確認します。</li>
				</ol>
				<ul>
					<li><strong>サービスの選択を保存できない</strong>場合は、共通設定のサイトキー・秘密キー・許可ホスト名の3点を確認します。</li>
					<li><strong>確認を完了するように表示される</strong>場合は、ページを開き直して再送します。JavaScriptが有効か、ブラウザの拡張機能やサイト側の制限がCAPTCHAの読み込みを止めていないかを確認します。</li>
					<li><strong>完了したのに届かない</strong>場合は、スパム対策ログと管理者確認待ちを確認します。実際にフォームを表示したホスト名がサービス側とこの画面の双方に登録されているか確認します。<code>www.example.com</code> と <code>example.com</code> は別々に確認してください。</li>
					<li><strong>キーを変えたあとに送れなくなった</strong>場合は、サイトキーと秘密キーが同じ登録から取得した組み合わせか、サービスを取り違えていないか確認します。</li>
					<li><strong>一時的にCAPTCHAを止めたい</strong>場合は、対象フォームのCAPTCHAを「使わない」にして保存します。標準Bot対策はフォーム別に設定できます。</li>
				</ul>
			</details>
			<details>
				<summary>ネットワークの詳細設定</summary>
				<p>別サイトからの送信を許可する場合や、信頼できるリバースプロキシ・IP属性表を使う場合に設定します。使わない項目は省略できます。</p>
				<ul>
					<li><code>origins</code> は送信を許可するサイトのオリジンです。例 <code>["https://example.com"]</code>。ページのパスは付けません。</li>
					<li><code>proxies</code> は転送ヘッダーを信頼するプロキシのIPまたはIP範囲です。例 <code>["192.0.2.0/24"]</code>。</li>
					<li><code>networks</code> はIP属性の一覧です。各行に <code>cidr</code>、<code>asn</code>、<code>country</code>、<code>provider</code>、<code>hosting</code>、<code>vpn</code> を指定します。有効期限は将来日時のUNIX秒を <code>network_expires</code> に指定します。</li>
				</ul>
				<p>IP属性表は、送信元のIPをASN・国・事業者・ホスティング・VPNの条件で判定するときに使います。登録した表に含まれないIPや、有効期限が過ぎた表では属性が不明となり、確認待ちになります。</p>
				<p>表の書式例。下の値は書き方の見本です。実際のIP範囲・属性・有効期限を指定してください。</p>
				<pre><code>{
  "networks": [
    {"cidr":"192.0.2.0/24","asn":64500,"country":"JP","provider":"事業者名","hosting":true,"vpn":false}
  ],
  "network_expires": <?php echo esc_html( (string) ( time() + 86400 ) ); ?>
}</code></pre>
				<p>フォーム別設定の <code>attributes</code> に条件を指定して初めて、この表による判定が有効になります。複数のIP範囲に当てはまる場合は、より狭い範囲が優先されます。</p>
				<label for="ybpcxf-site">許可Origin、信頼プロキシ、IP属性表（JSON）</label>
				<textarea class="large-text code" rows="8" id="ybpcxf-site" name="site"><?php echo esc_textarea( wp_json_encode( (object) $network, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
			</details>
			<?php submit_button( '共通設定を保存' ); ?>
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
		echo '<p>保存やメール送信の途中で処理が止まり、結果を確定できなかった送信が表示されます。受付が成立していれば「受付済みとして確定」、受付を閉じる場合は「受付を行わず終了」を選びます。</p>';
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
		echo '<p>フォーム番号と判定理由で対象を確認します。送信元はIPアドレスの代わりに識別値を表示します。詳細ログを有効にしたフォームでは、判定に使ったルールと結果も表示します。</p>';
		if ( ! YBPCXF_Spam_Storage::install() ) {
			echo '<p>スパム対策の保存先を作成できませんでした。</p>';
			return;
		}
		echo '<p>主な理由は、<code>bot_signal</code>（標準Bot判定）、<code>origin_mismatch</code>（許可されていない送信元サイト）、<code>advanced_spam</code>（追加ルールでスパム判定）です。ログの保持期間は7日です。</p>';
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
		echo '<p>判断が曖昧な送信をここで確認します。対象を開き、通常の問い合わせなら「承認して受付」、不要なら「却下」を押します。承認前は通常受付やメール送信を行いません。</p>';
		echo '<p>承認するとその送信を通常受付に進めます。一覧は新しい順で、100件を超える場合は「次のページ」で古い送信を開けます。確認待ちの内容は7日で期限切れになります。</p>';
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
