# VK AI Connect 開発ルール

Claude や Codex などの AI から WordPress サイトの記事を直接編集できるようにするプラグイン（実験段階）。目的の詳細は README.md を参照。

## ディレクトリ構成

- `vk-ai-connect.php`: プラグイン本体。定数定義と `inc/` のファイルの `require` だけを書く。処理は書かない
- `inc/<機能名>/`: 処理の本体。機能ごとにディレクトリを分ける（例: `inc/core/plugin-info.php`）
- `assets/`: 管理画面の CSS・JavaScript（「ユーザー > AI との接続」画面用）
- `languages/`: 翻訳ファイル（日本語。`.po` を直したら `msgfmt` で `.mo` も作り直す）
- `bin/`: 手元の確認用スクリプト（`oauth-smoke-test.sh`）
- `tests/`: PHPUnit テスト（`bootstrap.php` と `test-*.php`）

## コマンド

- `npm install`: 依存を入れる
- `npm run wp-env -- start`（または `npm start`）: wp-env を起動する
- `npm run phpunit`: PHPUnit を実行する（テスト用の `tests-cli` コンテナで実行される。`cli` に変えないこと）
- `npm run lint`: phpcs で検査する
- `npm run format`: phpcbf で自動整形する

## wp-env のポート

`.wp-env.json` にポート番号を書かない。変更は `.wp-env.override.json`（`.gitignore` 済み・コミットしない）で上書きする。

## 規約

- コーディング規約は WordPress Coding Standards に従う（`phpcs.xml.dist`）
- 関数・メソッドには PHPDoc を書き、新規作成・変更したら PHPUnit テストを書く
- 現在は実験段階のため、changelog（readme.txt / CHANGELOG.md）は書かない
