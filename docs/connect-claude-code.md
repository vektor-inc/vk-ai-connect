# Claude Code から手元の WordPress につなぐ（段階 1）

アプリケーションパスワード（WordPress 標準の、外部アプリ用のパスワード）で、Claude Code から手元の WordPress につなぐ手順です。一般のユーザー向けの形（ログインして「許可」を押す方式）は段階 3 で作ります。ここは検証用の仮のつなぎ方です。

## 前提

- WordPress 6.9 以上（Abilities API が WordPress 本体に入っているため）。PHP 7.4 以上
- このリポジトリで `composer install` を済ませ、`vendor/autoload.php` がある（無い場合、プラグインは窓口を開かず、何も起きない）
- プラグインを有効化している

窓口の URL は `<サイトの URL>/wp-json/mcp/mcp-adapter-default-server` です。

## 1. アプリケーションパスワードを発行する

管理画面の「ユーザー > プロフィール」の下のほうにある「アプリケーションパスワード」で、名前（例: `claude-code`）を入れて発行します。表示される値は一度しか出ないので控えます。

WP-CLI でも発行できます。

```bash
wp user application-password create <ユーザー名> claude-code --porcelain
```

### http:// のサイトで「アプリケーションパスワード」が出ない場合

WordPress は、HTTPS でないサイトでは、アプリケーションパスワードを使えない（欄が出ない・認証が 401 になる）ことが標準の挙動です。ただし、環境の種類が `local` のサイトでは http:// でも使えます。

- wp-env は環境の種類が `local` なので、そのまま使えます（動作確認済み）
- Local などで使えない場合は、`wp-config.php` に `define( 'WP_ENVIRONMENT_TYPE', 'local' );` を足します
- それでも使えない検証サイトでは、検証用のプラグインやテーマに `add_filter( 'wp_is_application_passwords_available', '__return_true' );` を足します（本番サイトでは使わないでください）

## 2. Claude Code に窓口を追加する

認証の値は、ユーザー名とアプリケーションパスワードを `:` でつないで Base64 にしたものです。

```bash
printf '%s' 'ユーザー名:アプリケーションパスワード' | base64
```

窓口を追加します。

```bash
claude mcp add --transport http vk-ai-connect \
  http://localhost:8888/wp-json/mcp/mcp-adapter-default-server \
  --header "Authorization: Basic <上で作った値>"
```

利用者の設定を書き換えずに試すときは、次の内容の一時ファイルを作り、`claude -p --strict-mcp-config --mcp-config <ファイル>` で渡します。終わったらファイルを消します（パスワード相当の値が入っているため、コミットしないでください）。

```json
{
  "mcpServers": {
    "vk-ai-connect": {
      "type": "http",
      "url": "http://localhost:8888/wp-json/mcp/mcp-adapter-default-server",
      "headers": { "Authorization": "Basic <上で作った値>" }
    }
  }
}
```

## 3. つながったか確かめる

Claude Code で「このサイトの情報を教えて」と頼みます。サイト名と WordPress のバージョンが返れば成功です。

窓口には、MCP Adapter の標準の 3 つの道具（`mcp-adapter-discover-abilities`・`mcp-adapter-get-ability-info`・`mcp-adapter-execute-ability`）が出ます。このプラグインの道具 `vk-ai-connect/get-site-info`（サイト名と WordPress のバージョンを返す読み取り専用の道具）は、`mcp-adapter-execute-ability` の `ability_name` に指定して呼ばれます。

### curl で確かめる

```bash
E=http://localhost:8888/wp-json/mcp/mcp-adapter-default-server
H=(-u 'ユーザー名:アプリケーションパスワード' -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream')

# 接続の開始。応答ヘッダーの Mcp-Session-Id を控える
curl -si "${H[@]}" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}' $E

# 以降は -H "Mcp-Session-Id: <控えた値>" を付ける
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","method":"notifications/initialized"}' $E
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' $E
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"mcp-adapter-execute-ability","arguments":{"ability_name":"vk-ai-connect/get-site-info","parameters":{}}}}' $E
```

## つながらないとき

- 401: アプリケーションパスワードが使えない状態です。上の「http:// のサイトで…」を確認します。ユーザー名とパスワードの組み合わせ違いも確認します
- 404: プラグインが有効でない、または `vendor/autoload.php` が無く窓口が開いていません。`composer install` を実行します
- 道具が見つからない: ログインしているユーザーに `read` 権限があるか確認します
