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

	private static function finish( $success, $form = 0, $review_page = 1, $reason = '' ) {
		$url = add_query_arg( array( 'page' => 'ybpcxf-spam', 'form' => $form, 'saved' => (int) $success, 'review_page' => $review_page, 'reason' => $reason ), admin_url( 'options-general.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ybp-cx-form' ), '', 403 );
		}
		check_admin_referer( 'ybpcxf_save_spam' );
		if ( '1' === self::post( 'save_common_sales' ) ) {
			$words = self::posted_sales_terms( array() );
			update_option( 'ybpcxf_sales_terms', $words, false );
			self::finish( get_option( 'ybpcxf_sales_terms' ) === $words, 0, 1, 'site_save' );
		}
		$id = absint( self::post( 'form_id' ) );
		if ( $id ) {
			$form = ybpcxf_get_form( $id );
			if ( ! $form || ! current_user_can( 'edit_post', $id ) ) {
				self::finish( false, $id );
			}
			if ( '1' === self::post( 'test_sales' ) ) {
				$sample = sanitize_textarea_field( self::post( 'sales_sample' ) );
				$stored = $form->get_settings()['spam_rules'] ?? array();
				$result = 'test_disabled';
				if ( YBPCXF_Spam::sales_enabled( $stored ) ) {
					$result = '' === trim( $sample ) ? 'test_empty' : ( YBPCXF_Spam::sales_match( array( $sample ), $stored ) ? 'test_review' : 'test_pass' );
				}
				self::finish( true, $id, 1, $result );
			}
			$provider = self::post( 'captcha_provider' );
			if ( isset( self::captcha_providers()[$provider] ) && self::captcha_missing( YBPCXF_Spam::site_settings()[$provider] ?? array() ) ) {
				self::finish( false, $id, 1, 'captcha_missing' );
			}
			$settings = get_post_meta( $id, '_ybpcxf_settings', true );
			$settings = is_array( $settings ) ? $settings : array();
			$rules = is_array( $settings['spam_rules'] ?? null ) ? $settings['spam_rules'] : array();
			if ( '' !== $provider && ! isset( self::captcha_providers()[$provider] ) ) {
				self::finish( false, $id, 1, 'rules' );
			}
			$rules['captcha'] = $provider;
			$rules['detailed_log'] = '1' === self::post( 'detailed_log' );
			$rules['sales_review'] = '1' === self::post( 'sales_review' );
			$rules['sales_use_common'] = '1' === self::post( 'sales_use_common' );
			$rules = self::posted_sales_terms( $rules );
			$settings['spam_standard_enabled'] = '1' === self::post( 'standard' );
			$settings['spam_rules'] = $rules;
			update_post_meta( $id, '_ybpcxf_settings', wp_slash( $settings ) );
			self::finish( get_post_meta( $id, '_ybpcxf_settings', true ) === $settings, $id, 1, 'form_save' );
		}
		$site = self::read_captcha_settings();
		if ( null !== $site ) {
			update_option( 'ybpcxf_spam_site', $site, false );
		}
		self::finish( null !== $site && YBPCXF_Spam::site_settings() === $site, 0, 1, null === $site ? 'site_input' : 'site_save' );
	}

	private static function posted_sales_terms( $rules ) {
		foreach ( array( 'sales_words', 'sales_offers', 'sales_topics' ) as $name ) {
			if ( isset( $_POST[$name] ) && is_string( $_POST[$name] ) ) {
				$words = preg_split( '/\R/u', sanitize_textarea_field( self::post( $name ) ) );
				$rules[$name] = array_values( array_unique( array_filter( array_map( 'trim', $words ?: array() ), 'strlen' ) ) );
			}
		}
		return $rules;
	}

	private static function captcha_providers() {
		return array( 'turnstile' => 'Turnstile', 'recaptcha' => 'reCAPTCHA v3' );
	}

	private static function captcha_missing( $entry ) {
		return array_values( array_filter(
			array( 'sitekey' => 'サイトキー', 'secret' => '秘密キー', 'hosts' => '許可ホスト名' ),
			static fn( $label, $key ) => empty( $entry[$key] ),
			ARRAY_FILTER_USE_BOTH
		) );
	}

	private static function captcha_status( $entry, $ready_label ) {
		$missing = self::captcha_missing( $entry );
		return $missing ? '設定不足（' . implode( '、', $missing ) . '）' : $ready_label;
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

	private static function read_captcha_settings() {
		$old = YBPCXF_Spam::site_settings();
		$data = $old;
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
			<?php
			$saved = '1' === $_GET['saved'];
			$reason = isset( $_GET['reason'] ) && is_string( $_GET['reason'] ) ? sanitize_key( wp_unslash( $_GET['reason'] ) ) : '';
			$messages = array(
				'captcha_missing' => '選んだサービスに必要な設定が足りません。下の「認証サービスの設定状況」で不足項目を確認してください。',
				'rules'           => 'フォームの設定を保存できませんでした。認証サービスを選び直してください。',
				'site_input'      => '共通設定を保存できませんでした。許可ホスト名には https:// やパスを入れず、1行につき1件を入力してください。',
				'form_save'       => 'フォームの保存結果を確認できませんでした。設定を開き直して確認してください。',
				'site_save'       => '共通設定の保存結果を確認できませんでした。設定を開き直して確認してください。',
			);
			$tests = array(
				'test_disabled' => '営業・勧誘への対策は無効です。チェックを入れて設定を保存してから試してください。',
				'test_empty'  => '文面を入力してから判定を試してください。',
				'test_review' => '判定結果：確認待ち。実際の送信なら営業・勧誘の疑いとして管理者確認待ちに入ります。',
				'test_pass'   => '判定結果：営業・勧誘の条件に該当しません。Bot対策やCAPTCHAは、この文面テストの対象外です。',
			);
			$message = $tests[$reason] ?? ( $saved ? ( $reason ? '設定を保存しました。下の設定状況に保存結果が表示されています。' : '処理しました。' ) : ( $messages[$reason] ?? '処理できませんでした。対象と設定を確認してください。' ) );
			?>
			<div class="notice <?php echo $saved ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $message ); ?></p></div>
		<?php endif; ?>
		<?php $site = YBPCXF_Spam::site_settings(); ?>
		<h2>認証サービスの設定状況</h2>
		<ul>
			<?php foreach ( self::captcha_providers() as $key => $label ) : ?>
				<li><strong><?php echo esc_html( $label ); ?></strong> — <?php echo esc_html( self::captcha_status( $site[$key] ?? array(), '設定値を保存済み' ) ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p>設定値を保存したあと、使用するフォームでサービスを有効にし、公開フォームから試しに送信してください。</p>
		<details>
			<summary>どこから設定するか</summary>
			<ul>
				<li><strong>標準Bot対策だけ使う</strong>場合は、対象フォームを選んで「表示」を押し、「標準Bot対策」が有効か確認します。CAPTCHAは「使わない」のままで構いません。</li>
				<li><strong>CAPTCHAを追加する</strong>場合は、サイト共通設定で使用するサービスのキーとホストを保存してから、対象フォームで同じサービスを選んで保存します。1フォームにつき1サービスを選びます。</li>
				<li><strong>営業・勧誘を確認待ちにする</strong>場合は、対象フォームで「営業・勧誘を確認待ちにする」を有効にして保存します。初期設定では通常どおり受け付け、通知します。</li>
				<li><strong>送信結果を調べる</strong>場合は、このページの「保留一覧」「受付結果の確認が必要な送信」「スパム対策ログ」を見ます。</li>
			</ul>
		</details>
		<h2>設定する場所を選ぶ</h2>
		<form method="get"><input type="hidden" name="page" value="ybpcxf-spam">
		<label for="ybpcxf-spam-view">表示する設定</label> <select id="ybpcxf-spam-view" name="form"><option value="0">サイト共通設定</option>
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
		YBPCXF_Pending_Report::render_digest_settings();
		self::render_uncertain();
		self::render_diagnostics();
		echo '</div>';
	}

	private static function render_form_config( $form ) {
		$rules = $form->get_settings()['spam_rules'] ?? array();
		$provider = $rules['captcha'] ?? '';
		$detailed = ! empty( $rules['detailed_log'] );
		$names = self::captcha_providers();
		$site = YBPCXF_Spam::site_settings();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $form->get_id() ); ?>">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<h2><?php echo esc_html( get_the_title( $form->get_id() ) ); ?>のスパム対策</h2>
			<p><strong>標準Bot対策：</strong><?php echo YBPCXF_Spam::enabled( $form ) ? '有効' : '無効'; ?></p>
			<p><strong>CAPTCHA：</strong><?php echo esc_html( isset( $names[$provider] ) ? $names[$provider] . ' — ' . self::captcha_status( $site[$provider] ?? array(), '有効（設定値を保存済み）' ) : '使わない' ); ?></p>
			<p><a href="<?php echo esc_url( add_query_arg( 'page', 'ybpcxf-spam', admin_url( 'options-general.php' ) ) ); ?>">サイト共通設定でキーとホスト名を確認する</a></p>
			<?php if ( 'recaptcha' === $provider ) : ?>
				<p>reCAPTCHA v3は送信ボタンを押したときに動作します。確認画面がある場合は、最後の送信で動作します。チェックボックスは表示されません。スコアが低い場合や認証結果を得られない場合は確認待ちになり、管理者へのメールは送信しません。結果は下のログで確認できます。</p>
			<?php endif; ?>
			<p><label><input type="checkbox" name="standard" value="1" <?php checked( YBPCXF_Spam::enabled( $form ) ); ?>> 標準Bot対策</label></p>
			<p class="description">標準Bot対策では、ダミー欄への入力による判定、送信元の確認、連続送信の制限、同じ内容の重複判定を行います。最初から有効で、外部サービスの登録は不要です。</p>
			<details>
				<summary>標準Bot対策の判定と送信結果</summary>
				<ul>
					<li>同じフォームに同じ送信元から送信できる回数は、5分に5回、1時間に15回までです。上限に達すると、送信画面に再試行までの秒数が表示されます。共有回線では複数の利用者が同じ送信元になる場合があります。</li>
					<li>同じフォームへ同じ送信元から同じ内容が10分以内に再送された場合は、重複受付を防ぎます。テストを続けるときは本文を変えてください。</li>
					<li>送信元サイトがフォームのサイトと異なる場合は、サイト共通設定で許可したオリジンかを確認します。同じサイトで使う場合は通常、追加設定は不要です。</li>
					<li>最後の送信で、設定した書式で入力者へメールを送信します。判定後に、フォームの入力内容と判定フラグを履歴に記録します。正常の場合だけ管理者へメールを送信します。</li>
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
			<h3>営業・勧誘への対策</h3>
			<p><strong>現在の設定：</strong><?php echo YBPCXF_Spam::sales_enabled( $rules ) ? '確認待ちにする' : '無効'; ?></p>
			<p><label><input type="checkbox" name="sales_review" value="1" <?php checked( YBPCXF_Spam::sales_enabled( $rules ) ); ?>> 営業・勧誘を確認待ちにする</label></p>
			<p class="description">SEO・MEO、広告運用、制作の営業、相互リンクなどの判定条件は組み込み済みです。有効にすると、条件に該当する送信は確認待ちになり、管理者には通知しません。管理画面で判定を変更しても、メールは送信しません。通常の問い合わせも条件に該当することがあります。追加語句の入力は任意です。</p>
			<p><strong>サイト共通の語句：</strong><?php echo YBPCXF_Spam::sales_uses_common( $rules ) ? '使う' : '使わない'; ?></p>
			<p><label><input type="checkbox" name="sales_use_common" value="1" <?php checked( YBPCXF_Spam::sales_uses_common( $rules ) ); ?>> サイト共通の語句も使う</label></p>
			<p><a href="<?php echo esc_url( add_query_arg( 'page', 'ybpcxf-spam', admin_url( 'options-general.php' ) ) . '#ybpcxf-common-sales' ); ?>">サイト共通の語句を管理する</a></p>
			<details>
				<summary>このフォームだけに語句を追加する</summary>
				<p>共通の語句を使う場合は、ここに入力した語句を共通一覧に加えて判定します。</p>
				<?php self::render_sales_terms( array( 'topics' => $rules['sales_topics'] ?? array(), 'offers' => $rules['sales_offers'] ?? array(), 'words' => $rules['sales_words'] ?? array() ) ); ?>
			</details>
			<?php submit_button( 'このフォームの設定を保存' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $form->get_id() ); ?>">
			<input type="hidden" name="test_sales" value="1">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<h3>営業・勧誘の判定を試す</h3>
			<p class="description">保存済みの設定で、入力した文面を判定します。受付・メール送信・文面の保存は行いません。</p>
			<p><label>試したい文面<br><textarea class="large-text" name="sales_sample" rows="4" required maxlength="10000" placeholder="例：SEO対策サービスのご提案です。"></textarea></label></p>
			<?php submit_button( '判定を試す', 'secondary' ); ?>
		</form>
		<?php
	}

	private static function render_sales_terms( $terms ) {
		$labels = array(
			'topics' => '営業の話題',
			'offers' => '勧誘によく使われる言い回し',
			'words'  => '単独で確認待ちにする語句（任意）',
		);
		?>
		<p>同じ入力欄に「営業の話題」と「勧誘の言い回し」が1語ずつあれば対象になります。「単独で確認待ちにする語句」は、1語だけで対象になります。</p>
		<?php foreach ( $labels as $key => $label ) : ?>
			<p><label><?php echo esc_html( $label ); ?>（1行に1語）<br>
				<textarea class="large-text" rows="5" name="<?php echo esc_attr( 'sales_' . $key ); ?>"><?php echo esc_textarea( implode( "\n", $terms[$key] ) ); ?></textarea></label></p>
		<?php endforeach;
	}

	private static function render_site_config() {
		$site = YBPCXF_Spam::site_settings();
		?>
		<h2 id="ybpcxf-common-sales">営業・勧誘の共通語句</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<input type="hidden" name="save_common_sales" value="1">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<p>ここで保存した一覧を、共通語句を使う設定のフォームで共有します。確認待ちへの振り分けは、各フォームで有効にした場合に行います。</p>
			<?php self::render_sales_terms( YBPCXF_Spam::common_sales_terms() ); ?>
			<?php submit_button( '共通語句を保存' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ybpcxf_save_spam">
			<?php wp_nonce_field( 'ybpcxf_save_spam' ); ?>
			<h2>CAPTCHAを設定する</h2>
			<p>使うサービス名をクリックすると入力欄が開きます。</p>
			<ol>
				<li>使うサービスで発行したサイトキーと秘密キーを入力します。</li>
				<li>フォームを表示するホスト名を入力し、下の「共通設定を保存」を押します。</li>
				<li>上の一覧で対象フォームを選び、「表示」を押します。CAPTCHAで同じサービスを選んで保存し、公開フォームから試しに送信します。</li>
			</ol>
			<?php foreach ( array( 'turnstile' => 'Turnstile', 'recaptcha' => 'reCAPTCHA v3' ) as $provider => $label ) : ?>
				<?php $entry = $site[$provider] ?? array(); ?>
				<details>
					<summary><strong><?php echo esc_html( $label ); ?></strong> — <?php echo esc_html( self::captcha_status( $entry, '設定値を保存済み' ) ); ?></summary>
					<fieldset aria-label="<?php echo esc_attr( $label ); ?>">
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
				</details>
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
		echo '<p>主な理由は、<code>bot_signal</code>（標準Bot判定）、<code>origin_mismatch</code>（許可されていない送信元サイト）、<code>advanced_spam</code>（追加ルールでスパム判定）、<code>sales_review</code>（営業・勧誘の疑い）です。ログの保持期間は7日です。</p>';
		echo '<table class="widefat striped"><thead><tr><th>日時</th><th>フォーム</th><th>理由</th><th>送信元の識別値</th><th>判定結果</th></tr></thead><tbody>';
		$captcha_labels = array(
			'recaptcha_pass'             => 'Google認証：通過',
			'recaptcha_review'           => 'Google認証：判定スコアが低く確認待ち',
			'recaptcha_spam'             => 'Google認証：ホスト名または操作が不一致',
			'recaptcha_captcha_required' => 'Google認証：認証結果なし、無効、または期限切れで確認待ち',
			'recaptcha_temp_error'       => 'Google認証：設定・通信・応答のエラーで確認待ち',
		);
		foreach ( YBPCXF_Spam_Storage::diagnostic_list() as $row ) {
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i:s', (int) $row['created'] ) ) . '</td><td>' . esc_html( $row['form_id'] )
				. '</td><td>' . esc_html( $captcha_labels[$row['status']] ?? $row['status'] ) . '</td><td>' . esc_html( $row['source_hash'] ) . '</td><td>'
				. esc_html( '[]' === $row['details'] ? '' : $row['details'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function review_page_number( $value ) {
		return is_string( $value ) && ctype_digit( $value ) ? max( 1, (int) $value ) : 1;
	}

	private static function render_reviews( $selected ) {
		echo '<h2 id="ybpcxf-pending-history">保留一覧</h2>';
		echo '<p>送信履歴から保留（フラグ1）だけを表示しています。「詳細を見る」で入力内容を確認できます。「スパム」または「正常」を押すと判定だけが変わり、メールは送信されません。</p>';
		echo '<p>一覧は新しい順で、100件を超える場合は「次のページ」で古い送信を開けます。確認待ちの内容は7日で期限切れになります。</p>';
		$requested = self::review_page_number( $_GET['review_page'] ?? '' );
		$result = YBPCXF_Spam_Storage::install() ? YBPCXF_Spam_Storage::review_page( $requested ) : null;
		if ( null === $result ) {
			echo '<p>保留一覧を取得できませんでした。</p>';
			return;
		}
		$rows = $result['rows'];
		if ( ! $rows ) {
			echo '<p>保留の送信はありません。</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th scope="col">受付番号</th><th scope="col">日時</th><th scope="col">フォーム</th><th scope="col">入力内容と判定</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$details = json_decode( $row['details'], true ) ?: array();
			$form = ybpcxf_get_form( (int) $row['form_id'] );
			$labels = $form ? array_column( $form->get_input_fields(), 'label', 'key' ) : array();
			?>
			<tr>
				<th scope="row"><?php echo esc_html( '#' . $row['id'] ); ?></th>
				<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $row['created'] ) ); ?></td>
				<td><?php echo esc_html( get_the_title( (int) $row['form_id'] ) ?: '#' . $row['form_id'] ); ?></td>
				<td><details>
				<summary aria-label="<?php echo esc_attr( '受付番号 ' . $row['id'] . ' の詳細を見る' ); ?>">詳細を見る</summary>
				<dl>
					<?php foreach ( $details['values'] ?? array() as $name => $value ) : ?>
						<dt><strong><?php echo esc_html( $labels[ $name ] ?? $name ); ?></strong></dt>
						<dd><?php echo nl2br( esc_html( is_array( $value ) ? implode( ', ', array_map( static fn( $part ) => is_scalar( $part ) ? (string) $part : '', $value ) ) : (string) $value ) ); ?></dd>
					<?php endforeach; ?>
				</dl>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ybpcxf_review_submission">
					<input type="hidden" name="review_page" value="<?php echo esc_attr( $result['page'] ); ?>">
					<input type="hidden" name="form_view" value="<?php echo esc_attr( $selected ); ?>">
					<input type="hidden" name="receipt" value="<?php echo esc_attr( $row['id'] ); ?>">
					<?php wp_nonce_field( 'ybpcxf_review_' . $row['id'] ); ?>
					<button class="button button-primary" name="decision" value="approve">正常</button>
					<button class="button" name="decision" value="reject">スパム</button>
				</form>
			</details></td>
			</tr>
			<?php
		}
		echo '</tbody></table>';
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
