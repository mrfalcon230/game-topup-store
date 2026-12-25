#!/usr/bin/env bash
# Install the repository's git hooks. Run once after cloning:
#   ./scripts/install-hooks.sh
set -euo pipefail
cd "$(dirname "$0")/.."

[ -d .git ] || { echo "not a git checkout"; exit 1; }
mkdir -p .git/hooks

cat > .git/hooks/pre-commit <<'HOOK'
#!/usr/bin/env bash
# Refuse a commit that carries a secret. Bypass only with --no-verify, and only
# when you are certain the hit is a fixture.
exec ./scripts/secret-scan.sh --staged
HOOK
chmod +x .git/hooks/pre-commit

# Same check on the commit message: a key pasted into a message is still a leak.
cat > .git/hooks/commit-msg <<'HOOK'
#!/usr/bin/env bash
msg_file="$1"
if grep -qE '(sk_live_|sk_test_|AKIA[0-9A-Z]{16}|ghp_[A-Za-z0-9]{36}|-----BEGIN [A-Z ]*PRIVATE KEY-----)' "$msg_file"; then
  echo "commit-msg: the message carries what looks like a key. Remove it." >&2
  exit 1
fi
HOOK
chmod +x .git/hooks/commit-msg

echo "installed .git/hooks/pre-commit and .git/hooks/commit-msg"
