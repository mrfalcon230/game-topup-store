#!/usr/bin/env bash
# Install the repository's git hooks. Run once after cloning:
#   ./scripts/install-hooks.sh
set -euo pipefail
cd "$(dirname "$0")/.."

[ -d .git ] || { echo "not a git checkout"; exit 1; }
mkdir -p .git/hooks

# The commit and push guards live in scripts/git-hooks/ so they are reviewed like
# any other code. Copying them into .git/hooks is what makes git run them.
install -m 755 scripts/git-hooks/pre-commit .git/hooks/pre-commit
install -m 755 scripts/git-hooks/pre-push .git/hooks/pre-push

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

echo "installed .git/hooks/pre-commit, .git/hooks/pre-push and .git/hooks/commit-msg"
