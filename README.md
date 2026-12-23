# FAS Toyama User Photo Camera

WordPress のユーザー一覧画面（`users.php`）に表示される自分のアイコンを、**その場でカメラ撮影した写真のみ**に変更できるプラグインです。

## 特徴

- ユーザー一覧画面のツールバーおよび自分の行アクションから撮影モーダルを開き、その場でカメラ撮影してアイコンを設定できます。
- ファイルアップロード機能は持ちません（カメラ撮影専用）。
- 撮影した写真は中央を正方形（`256×256px`）にトリミングし、サーバー側で JPEG として再エンコードしたうえで `wp-content/uploads/fas-toyama-user-photo-camera/` に保存します（メディアライブラリには登録しません）。
- アイコンの差し替えはユーザー一覧画面のテーブル内のみに限定します。
- 撮影済みの写真を削除して元のアイコンへ戻せます。
- プラグイン削除（アンインストール）時には、本プラグイン専用のユーザーメタと保存フォルダを自動で削除します。
- PHP・HTML・CSS・素の JavaScript のみで構成しており、jQuery や外部ライブラリ・ビルドツールを使用しません。

## 動作環境

- WordPress 7.2 以上
- PHP 8.3 以上
- カメラ機能（`navigator.mediaDevices.getUserMedia`）のため **HTTPS** または **`localhost`** 環境

## WordPress Playground で試す

- ブラウザ版 WordPress Playground:
  https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/hiroshisatoy/fas-toyama-user-photo-camera/main/blueprint.json

> **カメラ動作に関する補足**: ブラウザ版 `playground.wordpress.net` は内部の `<iframe>` 内で WordPress を動作させるため、ブラウザや iframe の権限ポリシー（`allow="camera"`）によりカメラ起動がブロックされる場合があります。カメラ撮影まで含めて試す場合は、以下のようにローカルの WordPress Playground CLI から `localhost` 上で起動してください。

```bash
npx @wp-playground/cli server --blueprint=./blueprint.json
```

## インストール（配布 ZIP）

1. [GitHub Releases](https://github.com/hiroshisatoy/fas-toyama-user-photo-camera/releases) から `fas-toyama-user-photo-camera.zip` をダウンロードします。
2. WordPress 管理画面の **プラグイン → プラグインを追加 → プラグインのアップロード** から ZIP をアップロードして有効化します。
3. **ユーザー → ユーザー一覧** を開き、「自分の写真を撮影」または自分の行の「写真を撮る」から撮影します。

## ライセンス

WordPress 本体と同じ [GNU General Public License v2.0 or later](LICENSE)（`GPL-2.0-or-later`）です。
