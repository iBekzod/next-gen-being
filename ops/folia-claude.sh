#!/bin/bash
# Wrapper that runs `claude` as the dedicated OS user `folia-ai`, the ONLY account allowed to read the setup-token.
# Install (root):  install -o root -g root -m 0755 ops/folia-claude.sh /usr/local/bin/folia-claude
# Called by php-fpm (www-data) through sudo:  sudo -n -u folia-ai -- /usr/local/bin/folia-claude -p ...
# (config: PROFILE_AI_CLI_RUN_AS="sudo,-n,-u,folia-ai,--"  PROFILE_AI_CLI_BINARY=/usr/local/bin/folia-claude)
# Token file path comes from /etc/folia-ai/env (FOLIA_AI_TOKEN_FILE=...), never from the caller: sudo resets the environment.
set -euo pipefail
umask 077
ENV_FILE=/etc/folia-ai/env
[ -r "$ENV_FILE" ] && . "$ENV_FILE"
TOKEN_FILE="${FOLIA_AI_TOKEN_FILE:-/etc/folia-ai/claude_oauth_token}"
[ -r "$TOKEN_FILE" ] || { echo "token file unreadable" >&2; exit 78; }
CLAUDE_CODE_OAUTH_TOKEN="$(tr -d '\n' < "$TOKEN_FILE")"
[ -n "$CLAUDE_CODE_OAUTH_TOKEN" ] || { echo "token empty" >&2; exit 78; }
export CLAUDE_CODE_OAUTH_TOKEN
export HOME="${FOLIA_AI_HOME:-/var/lib/folia-ai}"
unset ANTHROPIC_API_KEY ANTHROPIC_AUTH_TOKEN TELEGRAM_BOT_TOKEN TELEGRAM_STATE_DIR
exec "${FOLIA_AI_CLAUDE_BIN:-claude}" "$@"
