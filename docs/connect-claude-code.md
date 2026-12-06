# Claude Code から手元の WordPress につなぐ（段階 1）

アプリケーションパスワード（WordPress 標準の、外部アプリ用のパスワード）で、Claude Code から手元の WordPress につなぐ手順です。一般のユーザー向けの形（ログインして「許可」を押す方式）は段階 3 で作ります。ここは検証用の仮のつなぎ方で、README の「進め方」の段階 1 にあたります。

MCP サーバー（AI がつなぐ入口。以下「窓口」）は、このプラグインが WordPress サイトの中に開きます。

## 注意（先にお読みください）

- **権限の範囲**: アプリケーションパスワードは、このプラグインの道具だけに権限を絞るものではありません。標準の窓口には、ほかのプラグインが公開した道具（`meta.mcp.public` または `meta.public` が true のもの）も含まれます。管理者のアプリケーションパスワードを渡すと、書き換えができる道具も実行できる場合があります。検証には、`read` 権限だけを持つ専用ユーザー（例: 購読者）を使ってください。
- **失効**: 検証が終わったら、発行したアプリケーションパスワードを失効させてください（管理画面の「アプリケーションパスワード」で「取り消す」）。
- **通信の暗号化**: HTTP（http://）の通信は暗号化されません。HTTP で使ってよいのは、同じパソコンの中の接続（`localhost` などのループバック接続）だけです。LAN や外部のサーバーにつなぐときは、検証環境でも HTTPS を使ってください。
- **シェルの履歴**: `claude mcp add` の `--header` に入れた値は、シェルの履歴に残ります。履歴に残したくない場合は、後述の一時ファイルで渡す方法を使ってください。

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
- `local` の指定は、通信を暗号化するものではありません。http:// で使ってよいのは、同じパソコンの中の接続（`localhost` など）だけです
- LAN や外部のサーバー上の検証環境では、HTTPS にしてください

## 2. Claude Code に窓口を追加する

認証の値は、ユーザー名とアプリケーションパスワードを `:` でつないで Base64 にしたものです。アプリケーションパスワードは空白区切りで表示されますが、空白はそのまま入れて構いません。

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

まず `claude mcp list` で、追加した窓口が `Connected`（接続できている状態）と表示されることを確かめます。

次に Claude Code で「サイト名と WordPress のバージョンを教えて」と頼みます。サイト名と WordPress のバージョンが返れば成功です。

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
