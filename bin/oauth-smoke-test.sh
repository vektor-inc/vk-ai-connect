#!/usr/bin/env bash
# OAuth でつなぐ流れを、curl だけで通しで確かめる（手元の wp-env 用）.
#
# 流れ: 401 と WWW-Authenticate → 発見用の文書 → authorize → ログイン → 許可 → token →
#       Bearer で tools/list と道具の実行 → 「設定 > VK AI Connector」画面から今回の接続だけを切る → 401.
#
# 使い方: bin/oauth-smoke-test.sh [サイトの URL] [管理者のユーザー名]
#   既定は wp-env の http://localhost:8888 / admin。ポートを変えているときは第 1 引数で渡す.
#   管理者のパスワードは、引数では受け取らない（プロセス一覧に出るため）。
#   環境変数 VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD に入れるか、聞かれたときに入力する（入力は画面に出ない）.
#   Codex の発行元で試すときは、CLIENT_ID=https://chatgpt.com/oauth/codex/client.json CLIENT_NAME=Codex を付ける.
# 前提: wp-env が起動していて、パーマリンクが「投稿名」の形になっていること（/oauth/* に必須）。
#       サイトから claude.ai（Codex は chatgpt.com）へ通信できること（AI の説明書を取りに行くため）.
#
# 秘密の値（パスワード・認可コード・verifier・トークン）は、curl の引数に載せず、標準入力の設定（curl --config -）で渡す。
# 一時ファイル（Cookie）は、自分だけが読める権限で作り、終了時・中断時に消す.

set -u
set +x
umask 077

SITE="${1:-http://localhost:8888}"
USER_LOGIN="${2:-admin}"
if [ -n "${VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD:-}" ]; then
	USER_PASS="$VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD"
elif [ -t 0 ]; then
	read -r -s -p "管理者（${USER_LOGIN}）のパスワード: " USER_PASS
	echo
else
	echo "管理者のパスワードを、環境変数 VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD で渡してください。" >&2
	exit 1
fi
# 既定は Claude Code の client_id。戻り先は http://localhost の任意のポート（ポート番号は無視される）.
CLIENT_ID="${CLIENT_ID:-https://claude.ai/oauth/claude-code-client-metadata}"
CLIENT_NAME="${CLIENT_NAME:-Claude Code}"
REDIRECT_URI="http://localhost:54321/callback"
ENDPOINT="${SITE}/wp-json/mcp/mcp-oauth-server"
PAGE_URL="${SITE}/wp-admin/options-general.php?page=vk-ai-connector-core-connections"
JAR="$(mktemp)"
cleanup() { rm -f "$JAR"; }
trap cleanup EXIT
trap 'cleanup; exit 130' INT TERM HUP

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
fatal() {
	# fatal <説明>: これ以降は続けられないので、ここで終える（接続を切る処理まで進まない）.
	echo "FAIL: $1"
	echo "---- 中断: PASS=${PASS} FAIL=$((FAIL + 1))"
	exit 1
}

# curl の設定の 1 行を作る（値の \ と " を逃がす）。秘密の値は、これを標準入力から curl に渡す.
cfg() {
	local v="$2"
	v="${v//\\/\\\\}"
	v="${v//\"/\\\"}"
	printf '%s = "%s"\n' "$1" "$v"
}

# base64url を戻す.
b64url_decode() {
	local s="$1"
	s="${s//-/+}"
	s="${s//_/\/}"
	case $((${#s} % 4)) in
		2) s="${s}==" ;;
		3) s="${s}=" ;;
	esac
	printf '%s' "$s" | openssl base64 -d -A 2> /dev/null
}

# 1. 認証なしでは 401 と WWW-Authenticate が返る.
HEADERS="$(curl -si -X POST "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
	-d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}')"
head -1 <<< "$HEADERS" | grep -q ' 401'
check "認証なしは 401" $?
grep -qi '^www-authenticate: Bearer .*resource_metadata="'"${SITE}"'/.well-known/oauth-protected-resource"' <<< "$HEADERS"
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
{
	cfg url "${SITE}/wp-login.php"
	cfg header "Cookie: wordpress_test_cookie=WP%20Cookie%20check"
	cfg data-urlencode "log=${USER_LOGIN}"
	cfg data-urlencode "pwd=${USER_PASS}"
} | curl --config - -s -c "$JAR" -b "$JAR" -o /dev/null -d 'wp-submit=Log+In'
grep -q 'wordpress_logged_in' "$JAR"
check "ログインできた" $?
grep -q 'wordpress_logged_in' "$JAR" || fatal "ログインできなかったため、続けられません"

# 認可の手続き（authorize → 許可画面 → 許可）を 1 回行い、認可コードを CODE に入れる。
# get_code <verifier>
get_code() {
	local challenge html state consent_state consent_nonce location
	challenge="$(printf %s "$1" | openssl dgst -sha256 -binary | openssl base64 -A | tr '+/' '-_' | tr -d '=')"
	STATE="smoke$(date +%s)${RANDOM}"
	CODE=""
	CONSENT_HTML="$({
		cfg url "${SITE}/oauth/authorize?response_type=code&client_id=${CLIENT_ID}&redirect_uri=${REDIRECT_URI}&code_challenge=${challenge}&code_challenge_method=S256&state=${STATE}"
	} | curl --config - -s -L -b "$JAR" -c "$JAR")"
	consent_state="$(grep -o 'name="state" value="[^"]*"' <<< "$CONSENT_HTML" | head -1 | sed 's/.*value="//;s/"$//')"
	consent_nonce="$(grep -o 'name="mcp_consent_nonce" value="[^"]*"' <<< "$CONSENT_HTML" | head -1 | sed 's/.*value="//;s/"$//')"
	[ -n "$consent_state" ] || return 1
	location="$({
		cfg url "${SITE}/oauth/consent"
		cfg data-urlencode "state=${consent_state}"
		cfg data-urlencode "mcp_consent_nonce=${consent_nonce}"
	} | curl --config - -s -o /dev/null -D - -b "$JAR" -c "$JAR" -X POST -d 'mcp_action=allow' | grep -i '^location:' | tr -d '\r')"
	LOCATION="$location"
	CODE="$(sed -n 's/.*[?&]code=\([^&]*\).*/\1/p' <<< "$location")"
	[ -n "$CODE" ]
}

# 認可コードをトークンに換える。応答の本文を TOKEN_BODY に、HTTP ステータスを TOKEN_STATUS に入れる.
# exchange <code> <verifier>
exchange() {
	local out
	out="$({
		cfg url "${SITE}/oauth/token"
		cfg data-urlencode "code=$1"
		cfg data-urlencode "code_verifier=$2"
		cfg data-urlencode "redirect_uri=${REDIRECT_URI}"
		cfg data-urlencode "client_id=${CLIENT_ID}"
	} | curl --config - -s -X POST -d 'grant_type=authorization_code' -w $'\n%{http_code}')"
	TOKEN_STATUS="${out##*$'\n'}"
	TOKEN_BODY="${out%$'\n'*}"
}

new_verifier() { openssl rand -base64 48 | tr -d '=+/\n' | cut -c1-64; }

# 4. 許可画面が出て、許可すると認可コードが返る.
VERIFIER="$(new_verifier)"
get_code "$VERIFIER"
GOT=$?
grep -q 'name="mcp_action" value="allow"' <<< "$CONSENT_HTML"
check "許可画面が出る" $?
grep -q "${CLIENT_NAME}" <<< "$CONSENT_HTML"
check "許可を求めている AI の名前が出る" $?
grep -Eq '公開中の記事を書き換える|Rewrite published posts' <<< "$CONSENT_HTML"
check "公開中の記事を書き換える操作が表示される" $?
[ "$GOT" -eq 0 ]
check "許可すると認可コードが返る" $?
[ "$GOT" -eq 0 ] || fatal "認可コードが取れなかったため、続けられません"
grep -q "state=${STATE}" <<< "$LOCATION"
check "state がそのまま返る" $?

# 5. token: 正しい verifier で換えられる.
exchange "$CODE" "$VERIFIER"
ACCESS="$(sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p' <<< "$TOKEN_BODY")"
[ -n "$ACCESS" ]
check "アクセストークンが返る" $?
[ -n "$ACCESS" ] || fatal "アクセストークンが取れなかったため、続けられません"

# 同じ認可コードを、正しい verifier のままもう一度使っても断られる（コードの使い回しの拒否）.
USED_CODE="$CODE"
exchange "$USED_CODE" "$VERIFIER"
[ "$TOKEN_STATUS" -ge 400 ] && grep -q '"error"' <<< "$TOKEN_BODY"
check "使い終えた認可コードの再利用は断られる（HTTP ${TOKEN_STATUS}）" $?

# 別の認可の手続きで、未使用のコードを取り、形式は正しいが一致しない verifier では断られる（PKCE の照合）.
VERIFIER2="$(new_verifier)"
get_code "$VERIFIER2"
check "PKCE 確認用の未使用の認可コードが取れる" $?
exchange "$CODE" "$(new_verifier)"
[ "$TOKEN_STATUS" = "400" ] && grep -q '"error":"invalid_grant"' <<< "$TOKEN_BODY"
check "一致しない verifier は invalid_grant で断られる（HTTP ${TOKEN_STATUS}）" $?

# 6. Bearer で MCP を呼ぶ（トークンは curl の引数に載せない）.
mcp() {
	# mcp <本文> [セッション ID]。応答のヘッダーと本文を出力する.
	{
		cfg url "$ENDPOINT"
		cfg header "Authorization: Bearer ${ACCESS}"
		[ -n "${2:-}" ] && cfg header "Mcp-Session-Id: $2"
	} | curl --config - -si -X POST -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' -d "$1"
}
INIT="$(mcp '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}}')"
SESSION="$(grep -i '^mcp-session-id:' <<< "$INIT" | tr -d '\r' | sed 's/^[^:]*: *//')"
[ -n "$SESSION" ]
check "initialize できる（Mcp-Session-Id が返る）" $?
mcp '{"jsonrpc":"2.0","method":"notifications/initialized"}' "$SESSION" > /dev/null
TOOLS="$(mcp '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' "$SESSION")"
grep -q 'mcp-adapter-execute-ability' <<< "$TOOLS"
check "tools/list で道具の一覧が返る" $?
CALL="$(mcp '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"mcp-adapter-execute-ability","arguments":{"ability_name":"vk-ai-connector-core/get-site-info","parameters":{}}}}' "$SESSION")"
grep -q 'wp_version\|WordPress' <<< "$CALL"
RESULT=$?
check "道具（get-site-info）を実行できる" $RESULT
[ "$RESULT" -eq 0 ] || printf '  応答: %s\n' "$(printf '%s' "$CALL" | head -c 400)"

# 7. 今回のトークンの接続（app_pass_id と sub）を取り出し、その接続だけを画面から切る.
PAYLOAD="$(b64url_decode "$(cut -d. -f2 <<< "$ACCESS")")"
APP_PASS_ID="$(sed -n 's/.*"app_pass_id":"\([^"]*\)".*/\1/p' <<< "$PAYLOAD")"
SUB="$(sed -n 's/.*"sub":"\{0,1\}\([0-9][0-9]*\).*/\1/p' <<< "$PAYLOAD")"
[ -n "$APP_PASS_ID" ] && [ -n "$SUB" ]
check "トークンから、今回の接続（app_pass_id）とユーザー（sub）を取り出せる" $?
[ -n "$APP_PASS_ID" ] && [ -n "$SUB" ] || fatal "今回の接続を特定できないため、切断せずに終えます"

# 画面の切断フォームを 1 件ずつの行にする。
list_forms() {
	curl -s -b "$JAR" "$PAGE_URL" | tr '\n' ' ' | sed 's#</form>#</form>\n#g' | grep 'vk-ai-connector-core-revoke-form'
}
FORMS="$(list_forms)"
BEFORE_COUNT="$(grep -c . <<< "$FORMS")"
MINE="$(grep -F "name=\"uuid\" value=\"${APP_PASS_ID}\"" <<< "$FORMS" | grep -F "name=\"user_id\" value=\"${SUB}\"")"
MINE_COUNT="$(grep -c . <<< "$MINE")"
[ "$MINE_COUNT" -eq 1 ]
check "「設定 > VK AI Connector」画面に、今回の接続がちょうど 1 件出る（${MINE_COUNT} 件）" $?
[ "$MINE_COUNT" -eq 1 ] || fatal "今回の接続のフォームを 1 件に特定できないため、切断せずに終えます"
# 窓口を使ったあとなので、今回の接続の行には最後に使った日時が入る（「まだ使われていません」ではない）.
MY_ROW="$(curl -s -b "$JAR" "$PAGE_URL" | tr '\n' ' ' | sed 's#</tr>#</tr>\n#g' | grep -F "${APP_PASS_ID}")"
[ -n "$MY_ROW" ] && ! grep -q 'まだ使われていません\|Not used yet' <<< "$MY_ROW"
check "窓口を使った接続は、最後に使った日時が記録されている" $?

NONCE="$(grep -o 'name="_wpnonce" value="[^"]*"' <<< "$MINE" | head -1 | sed 's/.*value="//;s/"$//')"
# nonce が無い切断は断られる.
CODE_NO_NONCE="$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "${SITE}/wp-admin/admin-post.php" -d 'action=vk_ai_connector_core_revoke_connection' -d "uuid=${APP_PASS_ID}" -d "user_id=${SUB}")"
[ "$CODE_NO_NONCE" = "403" ]
check "nonce が無い切断は 403 で断られる（HTTP ${CODE_NO_NONCE}）" $?
{
	cfg url "${SITE}/wp-admin/admin-post.php"
	cfg data-urlencode "uuid=${APP_PASS_ID}"
	cfg data-urlencode "_wpnonce=${NONCE}"
} | curl --config - -s -o /dev/null -b "$JAR" -X POST -d 'action=vk_ai_connector_core_revoke_connection' -d "user_id=${SUB}"

# 今回の接続だけが消え、ほかの接続は残る.
FORMS_AFTER="$(list_forms)"
AFTER_COUNT="$(grep -c . <<< "$FORMS_AFTER")"
! grep -qF "name=\"uuid\" value=\"${APP_PASS_ID}\"" <<< "$FORMS_AFTER"
check "今回の接続が画面から消える" $?
[ "$AFTER_COUNT" -eq $((BEFORE_COUNT - 1)) ]
check "ほかの接続は残る（${BEFORE_COUNT} 件 → ${AFTER_COUNT} 件）" $?

# 8. 切った後は 401.
AFTER="$(mcp '{"jsonrpc":"2.0","id":4,"method":"tools/list"}' "$SESSION")"
head -1 <<< "$AFTER" | grep -q ' 401'
check "接続を切った後は 401" $?

echo "---- 結果: PASS=${PASS} FAIL=${FAIL}"
[ "$FAIL" -eq 0 ]
