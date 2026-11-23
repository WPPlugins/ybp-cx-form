=== YBP CX Form ===
Contributors: minin4728
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

フォーム専用ページやショートコードで使えるWordPress用フォームです。送信前の確認画面と送信完了画面を設定できます。

== 説明 ==

* フォーム専用ページ、ショートコード、または両方でフォームを公開できます。
* 入力欄の配置、確認画面、完了画面、管理者宛ての通知、自動返信をフォームごとに設定できます。
* 標準のスパム対策は初期状態で有効です。スパムやBotと判定した送信には完了表示を返し、問い合わせの登録やメール送信を行いません。
* 高度な対策はWordPressの「設定」→「Contact X Form スパム対策」でフォームごとに設定します。Turnstile、reCAPTCHA v3、送信元や本文の条件を必要に応じて設定できます。
* 判断が曖昧な送信は管理者確認待ちに保存されます。承認後に通常受付に進みます。

== インストール・更新 ==

1. WordPressの「プラグイン」→「新規プラグインを追加」→「プラグインのアップロード」でZIPを指定します。
2. 新規の場合はプラグインを有効化します。既にインストールしている場合はWordPressの上書き更新を使用します。
3. 既存サイトのキャッシュを使っている場合は更新後に消去します。

== 外部サービス ==

標準対策は外部サービスを使いません。TurnstileまたはreCAPTCHA v3を有効にしたフォームでは、選んだサービスのJavaScriptが読み込まれます。送信時に確認用のトークンをサービスへ送ります。サーバー側のトークン検証でフォームの本文は送信しません。

* Cloudflare利用条件: https://www.cloudflare.com/website-terms/
* Cloudflareプライバシーポリシー: https://www.cloudflare.com/privacypolicy/
* Google利用規約: https://policies.google.com/terms
* Googleプライバシーポリシー: https://policies.google.com/privacy

== 変更履歴 ==

= 1.1.1 =

* CAPTCHAのサイトキー、秘密キー、許可ホスト名をそれぞれ専用欄で設定できます。
* 秘密キーの値を表示せず、設定済みかどうかを表示します。

* 設定画面に、各サービスのキー発行手順、スパム対策ルールの書き方、管理者確認待ちの操作説明を追加しました。

= 1.1.0 =

* 通常POSTとAjaxの両方に、標準のスパム対策を追加しました。
* 任意のCAPTCHA連携、送信元・ドメイン・本文の判定、管理者の確認待ちを追加しました。
* 管理者通知と自動返信の結果を別々に保持し、再試行時に成功済みのメールを繰り返し送らないようにしました。
