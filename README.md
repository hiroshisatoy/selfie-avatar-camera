# Selfie Avatar Camera

WordPress のプロフィール写真 (アバター) を、**その場でカメラ撮影した自分の写真のみ**に変更できるプラグインです。ユーザー一覧画面 (`users.php`)、プロフィール画面 (`profile.php` / `user-edit.php`)、管理バー、フロントエンドの投稿者欄・コメント欄など、サイト全体の `get_avatar()` 表示に反映されます。

このプラグインは、2026年12月23日 (水) に開催された [Toyama WordPress Meetup 勉強会 第93回](https://www.meetup.com/ja-jp/toyama-wordpress-meetup/events/317732325/) のワークショップ「オリジナルプラグインを作ってみよう！（AIの力を借りて）」で作成しました。

## 特徴

- **ユーザー一覧画面** (ツールバー・自分の行アクション) および**プロフィール画面の「プロフィール写真」欄**からカメラ撮影モーダルを開き、その場で撮影してアイコンへ反映できます。
- ファイルアップロード機能は持ちません (カメラ撮影専用)。
- 撮影時に以下の**5種類のフレーム・エフェクト**を選択でき、カメラプレビュー上にリアルタイムで反映されます (撮影後プレビューでの切り替えにも対応)。
  - **なし**: 標準の正方形写真
  - **丸い切り抜き**: 透過 PNG による円形切り抜き + リング枠
  - **写真フレーム**: ポラロイド風の白枠 + 撮影日付入りフレーム
  - **派手**: レインボー & ゴールド枠 + キラキラ星・コンフェッティ装飾
  - **メガネ付き**: カメラ映像の目元に黒ぶちメガネをリアルタイム合成して撮影
- **クリック拡大表示**: ユーザー一覧画面やプロフィール画面のプロフィール写真をクリックすると、モーダルで大きく拡大して確認でき、右クリックから画像を保存できます (`Escape` キーや外側クリックで閉じられます)。
- 撮影した写真はサーバー側で検証・再エンコード (`256×256px` の JPEG または透過 PNG) のうえデータベース (`wp_usermeta`) に保存し、専用エンドポイント経由で配信します (`wp-content/uploads/` にはファイルを保存せず、メディアライブラリにも登録しません)。写真の撮影・変更・リセットはログイン済み本人のみ実行でき、表示自体はサイト全体 (フロントエンド含む) で閲覧できます。
- **写真のリセット**: プロフィール画面 (プロフィール写真欄および撮影モーダル内) の「写真をリセット」ボタンからいつでも元のアイコンへ戻せます。
- プラグイン削除 (アンインストール) 時には、本プラグイン専用のユーザーメタ (および旧バージョンの保存フォルダーが存在する場合はそちらも) を自動で削除します。
- PHP・HTML・CSS・素の JavaScript のみで構成しており、jQuery や外部ライブラリ・ビルドツールを使用しません。

## 動作環境

- WordPress 7.2以上
- PHP 8.3以上
- カメラ機能 (`navigator.mediaDevices.getUserMedia`) のため **HTTPS** または **`localhost`** 環境

## WordPress Playground で試す

- ブラウザー版 WordPress Playground:
  https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/hiroshisatoy/selfie-avatar-camera/main/blueprint.json

> **カメラ動作に関する補足**: ブラウザー版 `playground.wordpress.net` は内部の `<iframe>` 内で WordPress を動作させるため、ブラウザーや iframe の権限ポリシー (`allow="camera"`) によりカメラ起動がブロックされる場合があります。カメラ撮影まで含めて試す場合は、以下のようにローカルの WordPress Playground CLI から `localhost` 上で起動してください。

```bash
npx @wp-playground/cli server --blueprint=./blueprint.json
```

## インストール (配布 ZIP)

1. [GitHub Releases](https://github.com/hiroshisatoy/selfie-avatar-camera/releases) から `selfie-avatar-camera.zip` をダウンロードします。
2. WordPress 管理画面の「プラグイン」>「プラグインを追加」>「プラグインのアップロード」から ZIP をアップロードして有効化します。
3. 「ユーザー」>「ユーザー一覧」または「ユーザー」>「プロフィール」を開き、「自分の写真を撮影」から撮影します。

## ライセンス

WordPress 本体と同じ [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`) です。
