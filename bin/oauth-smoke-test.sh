#!/usr/bin/env bash
# OAuth でつなぐ流れを、curl だけで通しで確かめる（手元の wp-env 用）.
#
# 流れ: 401 と WWW-Authenticate → 発見用の文書 → authorize → ログイン → 許可 → token →
#       Bearer で tools/list と道具の実行 → 「AI との接続」画面から接続を切る → 401.
#
# 使い方: bin/oauth-smoke-test.sh [サイトの URL] [管理者のユーザー名] [管理者のパスワード]
# 既定は wp-env の http://localhost:8888 / admin / password。ポートを変えているときは第 1 引数で渡す.
# 前提: wp-env が起動していて、パーマリンクが「投稿名」の形になっていること（/oauth/* に必須）。
#       サイトから claude.ai へ通信できること（AI の説明書を取りに行くため）.

set -u

SITE="${1:-http://localhost:8888}"
USER_LOGIN="${2:-admin}"
USER_PASS="${3:-password}"
# 既定は Claude Code の client_id（Codex を試すときは CLIENT_ID=https://chatgpt.com/oauth/codex/client.json CLIENT_NAME=Codex を付ける）。戻り先は http://localhost の任意のポート（ポート番号は無視される）.
CLIENT_ID="${CLIENT_ID:-https://claude.ai/oauth/claude-code-client-metadata}"
CLIENT_NAME="${CLIENT_NAME:-Claude Code}"
REDIRECT_URI="http://localhost:54321/callback"
ENDPOINT="${SITE}/wp-json/mcp/mcp-oauth-server"
JAR="$(mktemp)"
trap 'rm -f "$JAR"' EXIT

PASS=0
FAIL=0
check() {
	# check <説明> <条件が成り立つなら 0>
	if [ "$2" -eq 0 ]; then
		echo "PASS: $1"
		PASS=$((PASS + 1))
	else
		echo "FAIL: $1"
		FAIL=$((FAIL + 1))
	fi
}

# 1. 認証なしでは 401 と WWW-Authenticate が返る.
HEADERS="$(curl -si -X POST "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
	-d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}')"
echo "$HEADERS" | head -1 | grep -q ' 401'
check "認証なしは 401" $?
echo "$HEADERS" | grep -qi '^www-authenticate: Bearer .*resource_metadata="'"${SITE}"'/.well-known/oauth-protected-resource"'
check "WWW-Authenticate に resource_metadata がある" $?

# 2. 発見用の文書.
curl -s "${SITE}/.well-known/oauth-protected-resource" | grep -q '"authorization_servers"'
check "oauth-protected-resource が返る" $?
AS="$(curl -s "${SITE}/.well-known/oauth-authorization-server")"
grep -q '"authorization_endpoint"' <<< "$AS"
check "oauth-authorization-server が返る" $?
grep -q '"code_challenge_methods_supported":\["S256"\]' <<< "$AS"
check "PKCE（S256）に対応と書いてある" $?

# 3. 管理者としてログインする（ブラウザで先にログインしている状態を再現）.
curl -s -c "$JAR" -b "$JAR" -o /dev/null -H 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' \
	--data-urlencode "log=${USER_LOGIN}" --data-urlencode "pwd=${USER_PASS}" -d 'wp-submit=Log+In' "${SITE}/wp-login.php"
grep -q 'wordpress_logged_in' "$JAR"
check "ログインできた" $?

# 4. authorize（PKCE つき）。ログイン済みなので、許可画面へ進む.
VERIFIER="$(openssl rand -base64 48 | tr -d '=+/\n' | cut -c1-64)"
CHALLENGE="$(printf %s "$VERIFIER" | openssl dgst -sha256 -binary | openssl base64 -A | tr '+/' '-_' | tr -d '=')"
STATE="smoke$(date +%s)"
AUTH_URL="${SITE}/oauth/authorize?response_type=code&client_id=${CLIENT_ID}&redirect_uri=${REDIRECT_URI}&code_challenge=${CHALLENGE}&code_challenge_method=S256&state=${STATE}"
CONSENT_HTML="$(curl -s -L -b "$JAR" -c "$JAR" "$AUTH_URL")"
grep -q 'name="mcp_action" value="allow"' <<< "$CONSENT_HTML"
check "許可画面が出る" $?
grep -q "${CLIENT_NAME}" <<< "$CONSENT_HTML"
check "許可を求めている AI の名前が出る" $?
grep -q '公開中の記事' <<< "$CONSENT_HTML"
check "公開中の記事も書き換わることが伝わる（日本語のサイトの場合）" $?

# 5. 許可を押す。戻り先 URL に認可コードが付いて返る.
CONSENT_STATE="$(echo "$CONSENT_HTML" | grep -o 'name="state" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')"
CONSENT_NONCE="$(echo "$CONSENT_HTML" | grep -o 'name="mcp_consent_nonce" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')"
LOCATION="$(curl -s -o /dev/null -D - -b "$JAR" -c "$JAR" -X POST "${SITE}/oauth/consent" \
	--data-urlencode "state=${CONSENT_STATE}" --data-urlencode "mcp_consent_nonce=${CONSENT_NONCE}" -d 'mcp_action=allow' | grep -i '^location:' | tr -d '\r')"
CODE="$(echo "$LOCATION" | sed -n 's/.*[?&]code=\([^&]*\).*/\1/p')"
[ -n "$CODE" ]
check "許可すると認可コードが返る" $?
grep -q "state=${STATE}" <<< "$LOCATION"
check "state がそのまま返る" $?

# 6. token（PKCE の verifier つき）。認可コードをアクセストークンに換える.
TOKEN_JSON="$(curl -s -X POST "${SITE}/oauth/token" -d 'grant_type=authorization_code' --data-urlencode "code=${CODE}" \
	--data-urlencode "redirect_uri=${REDIRECT_URI}" --data-urlencode "client_id=${CLIENT_ID}" --data-urlencode "code_verifier=${VERIFIER}")"
ACCESS="$(echo "$TOKEN_JSON" | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')"
[ -n "$ACCESS" ]
check "アクセストークンが返る" $?
# 間違った verifier では換えられない（PKCE）.
BAD="$(curl -s -X POST "${SITE}/oauth/token" -d 'grant_type=authorization_code' --data-urlencode "code=${CODE}" \
	--data-urlencode "redirect_uri=${REDIRECT_URI}" --data-urlencode "client_id=${CLIENT_ID}" --data-urlencode 'code_verifier=wrong')"
grep -q '"error"' <<< "$BAD"
check "認可コードの使い回し・間違った verifier は断られる" $?

# 7. Bearer で MCP を呼ぶ.
MCP() {
	# MCP <本文> [追加のヘッダー]
	curl -s -X POST "$ENDPOINT" -H "Authorization: Bearer ${ACCESS}" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' "${@:2}" -d "$1"
}
INIT="$(curl -si -X POST "$ENDPOINT" -H "Authorization: Bearer ${ACCESS}" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
	-d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}}')"
SESSION="$(echo "$INIT" | grep -i '^mcp-session-id:' | tr -d '\r' | sed 's/^[^:]*: *//')"
[ -n "$SESSION" ]
check "initialize できる（Mcp-Session-Id が返る）" $?
MCP '{"jsonrpc":"2.0","method":"notifications/initialized"}' -H "Mcp-Session-Id: ${SESSION}" > /dev/null
TOOLS="$(MCP '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' -H "Mcp-Session-Id: ${SESSION}")"
grep -q 'mcp-adapter-execute-ability' <<< "$TOOLS"
check "tools/list で道具の一覧が返る" $?
CALL="$(MCP '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"mcp-adapter-execute-ability","arguments":{"ability_name":"vk-ai-connect/get-site-info","parameters":{}}}}' -H "Mcp-Session-Id: ${SESSION}")"
printf '%s' "$CALL" | grep -q 'wp_version\|WordPress'
RESULT=$?
check "道具（get-site-info）を実行できる" $RESULT
[ "$RESULT" -eq 0 ] || printf '  応答: %s\n' "$(printf '%s' "$CALL" | head -c 400)"

# 8. 「AI との接続」画面に出て、画面から切れる.
PAGE="$(curl -s -b "$JAR" -c "$JAR" "${SITE}/wp-admin/users.php?page=vk-ai-connect-connections")"
grep -q 'vk-ai-connect-revoke-form' <<< "$PAGE"
check "「AI との接続」画面につないだ AI が出る" $?
FORM="$(echo "$PAGE" | tr '\n' ' ' | grep -o '<form[^>]*vk-ai-connect-revoke-form.*</form>' | sed 's#</form>.*##')"
UUID="$(echo "$FORM" | grep -o 'name="uuid" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')"
OWNER="$(echo "$FORM" | grep -o 'name="user_id" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')"
NONCE="$(echo "$FORM" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')"
# nonce が無い送信は断られる.
CODE_NO_NONCE="$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "${SITE}/wp-admin/admin-post.php" -d 'action=vk_ai_connect_revoke_connection' --data-urlencode "uuid=${UUID}" -d "user_id=${OWNER}")"
[ "$CODE_NO_NONCE" = "403" ]
check "nonce が無い切断は 403 で断られる（HTTP ${CODE_NO_NONCE}）" $?
curl -s -o /dev/null -b "$JAR" -X POST "${SITE}/wp-admin/admin-post.php" -d 'action=vk_ai_connect_revoke_connection' \
	--data-urlencode "uuid=${UUID}" -d "user_id=${OWNER}" --data-urlencode "_wpnonce=${NONCE}"

# 9. 切った後は 401.
AFTER="$(curl -si -X POST "$ENDPOINT" -H "Authorization: Bearer ${ACCESS}" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
	-H "Mcp-Session-Id: ${SESSION}" -d '{"jsonrpc":"2.0","id":4,"method":"tools/list"}')"
echo "$AFTER" | head -1 | grep -q ' 401'
check "接続を切った後は 401" $?

echo "---- 結果: PASS=${PASS} FAIL=${FAIL}"
[ "$FAIL" -eq 0 ]
