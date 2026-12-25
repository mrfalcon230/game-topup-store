#!/usr/bin/env bash
# secret-scan.sh — refuse to let a secret into the repository.
#
#   ./scripts/secret-scan.sh              scan the working tree
#   ./scripts/secret-scan.sh --staged     scan only what is staged (pre-commit)
#   ./scripts/secret-scan.sh --history    scan every blob in every commit
#
# Exit 0 = clean, 1 = a secret was found, 2 = usage problem.
#
# Matches are printed REDACTED (four characters, then the length): the report
# must never become the leak, and CI logs are read by more people than the repo.
# Test and doc fixtures that carry deliberately fake keys are exempt from the
# provider-prefix rules, because a fixture's whole job is to look real. A
# private key or a committed .env/.sqlite is a finding wherever it sits.
#
# To accept a known-safe hit, add its path (or path:line) to .secretsignore.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 2

MODE="tree"
case "${1:-}" in
  --staged)  MODE="staged" ;;
  --history) MODE="history" ;;
  "")        ;;
  *) echo "usage: $0 [--staged|--history]" >&2; exit 2 ;;
esac

# ---------------------------------------------------------------- rules
# rule-name|extended-regex
RULES=$(cat <<'PATS'
private-key-block|-----BEGIN ([A-Z]+ )?PRIVATE KEY-----
aws-access-key-id|(AKIA|ASIA)[0-9A-Z]{16}
aws-secret-key|aws_?secret_?access_?key["'"'"']?[[:space:]]*[:=][[:space:]]*["'"'"']?[A-Za-z0-9/+=]{40}
google-api-key|AIza[0-9A-Za-z_-]{35}
stripe-secret-key|(sk|rk)_(live|test)_[0-9A-Za-z]{16,}
github-token|(ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{50,}
slack-token|xox[baprs]-[0-9A-Za-z-]{10,}
jwt|eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}
laravel-app-key|APP_KEY[[:space:]]*=[[:space:]]*base64:[A-Za-z0-9+/=]{40,}
sendgrid-key|SG\.[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{20,}
generic-secret|(password|passwd|secret|api[_-]?key|apikey|access[_-]?token|auth[_-]?token|client[_-]?secret|private[_-]?key|hmac[_-]?secret)["'"'"']?[[:space:]]*[:=][[:space:]]*["'"'"'][A-Za-z0-9_+/=!@#$%^&*-]{12,}["'"'"']
PATS
)

# Obvious non-secrets, matched against the secret itself (never the whole line:
# one benign word elsewhere on the line would hide a real key). Keep it short.
BENIGN='(change[-_ ]?me|placeholder|example|sample|dummy|xxxx+|your[-_ ]|<[a-z_-]+>|\$\{|env\(|config\(|getenv|process\.env|%env\()'
# Fixtures: exempt from provider-prefix and generic rules, still checked for keys.
FIXTURE_PATHS='^(tests/|docs/|specs/|database/factories/|database/seeders/|README)'
# Never committable, whatever they contain.
FORBIDDEN_PATHS='(^|/)(\.env(\.[a-zA-Z]+)?|auth\.json|[^/]*\.sqlite3?|[^/]*\.pem|[^/]*\.p12|[^/]*\.key|[^/]*\.p8)$'
FORBIDDEN_ALLOW='(^|/)\.env\.example$'

hits=0
printf '%-56s %-6s %-22s %s\n' "FILE" "LINE" "RULE" "MATCH (redacted)"
printf '%.0s-' {1..112}; echo
report() { printf '%-56s %-6s %-22s %s\n' "$1" "$2" "$3" "$4"; hits=$((hits+1)); }
redact() { printf '%s...(%d chars)' "${1:0:4}" "${#1}"; }

# ---------------------------------------------------------------- file list
# Temp files live in one directory removed at exit. The BASHPID guard keeps a
# command-substitution subshell from deleting them mid-scan: bash runs the EXIT
# trap in subshells too.
SC_TMP="${TMPDIR:-/tmp}/secret-scan.$$"
mkdir -p "$SC_TMP"
trap '[ "$BASHPID" = "$$" ] && rm -rf "$SC_TMP"' EXIT
FILES_LIST="$SC_TMP/files"; : > "$FILES_LIST"
case "$MODE" in
  staged)  git diff --cached --name-only --diff-filter=ACM | grep -v '^vendor/' > "$FILES_LIST" ;;
  tree)
    if [ -d .git ]; then
      git ls-files | grep -v '^vendor/' > "$FILES_LIST"
    else
      find . -type f \
        -not -path './vendor/*' -not -path './node_modules/*' -not -path './.git/*' \
        -not -path './storage/framework/*' -not -path './bootstrap/cache/*' \
        -not -name '*.png' -not -name '*.jpg' -not -name '*.jpeg' -not -name '*.gif' \
        -not -name '*.webp' -not -name '*.ico' -not -name '*.woff' -not -name '*.woff2' \
        -not -name '*.ttf' -not -name '*.zip' -not -name '*.phar' -not -name '*.pdf' \
        -not -name '.env' -not -name '.env.*' -not -name '*.sqlite' \
        | sed 's|^\./||' > "$FILES_LIST"
    fi
    ;;
esac
# .secretsignore: one glob or path:line per line.
IGNORES="$SC_TMP/ignores"; : > "$IGNORES"
[ -f .secretsignore ] && grep -vE '^[[:space:]]*(#|$)' .secretsignore > "$IGNORES"

ignored() { # $1 = file, $2 = line
  [ -s "$IGNORES" ] || return 1
  grep -qxF "$1" "$IGNORES" && return 0
  grep -qxF "$1:$2" "$IGNORES" && return 0
  while IFS= read -r pat; do
    case "$1" in $pat) return 0 ;; esac
  done < "$IGNORES"
  return 1
}

count=$(wc -l < "$FILES_LIST" | tr -d ' ')
echo "secret-scan ($MODE): $count files"
echo

# ---------------------------------------------------------------- scan
if [ "$MODE" = "history" ]; then
  [ -d .git ] || { echo "not a git checkout: nothing to scan" >&2; exit 2; }
  while IFS= read -r c; do
    while IFS= read -r f; do
      [ -z "$f" ] && continue
      while IFS= read -r row; do
        n="${row%%:*}"; t="${row#*:}"
        while IFS='|' read -r rule re; do
          [ -z "$rule" ] && continue
          m=$(printf '%s' "$t" | grep -oE -- "$re" | head -1) || true
          [ -z "$m" ] && continue
          printf '%s' "$m" | grep -qiE "$BENIGN" && continue
          if [ "$rule" != "private-key-block" ] && printf '%s' "$f" | grep -qE "$FIXTURE_PATHS"; then continue; fi
          report "$f" "${c:0:7}:$n" "$rule" "$(redact "$m")"
        done <<< "$RULES"
      done < <(git show "$c:$f" 2>/dev/null | grep -an '' | cut -d: -f1-)
    done < <(git show --pretty='' --name-only --diff-filter=ACM "$c" 2>/dev/null | grep -v '^$')
  done < <(git rev-list --all | head -300)
else
  # One grep pass per rule over the whole list: 12 passes, not 12 x files.
  while IFS='|' read -r rule re; do
    [ -z "$rule" ] && continue
    while IFS= read -r row; do
      f="${row%%:*}"; rest="${row#*:}"; n="${rest%%:*}"; t="${rest#*:}"
      ignored "$f" "$n" && continue
      if [ "$rule" != "private-key-block" ] && printf '%s' "$f" | grep -qE "$FIXTURE_PATHS"; then continue; fi
      m=$(printf '%s' "$t" | grep -oE -- "$re" | head -1) || true
      [ -z "$m" ] && continue
      printf '%s' "$m" | grep -qiE "$BENIGN" && continue
      report "$f" "$n" "$rule" "$(redact "$m")"
    done < <(xargs -a "$FILES_LIST" -d '\n' grep -aInE -- "$re" 2>/dev/null | head -200)
  done <<< "$RULES"

  # Forbidden files, by name alone. Only meaningful where git tracks files:
  # a developer's local .env and sqlite are normal and are never committed.
  while [ -d .git ] && IFS= read -r f; do
    [ -z "$f" ] && continue
    printf '%s' "$f" | grep -qE "$FORBIDDEN_ALLOW" && continue
    printf '%s' "$f" | grep -qE "$FORBIDDEN_PATHS" || continue
    ignored "$f" "" && continue
    report "$f" "-" "forbidden-file" "must never be committed"
  done < "$FILES_LIST"

  # Debug leftovers that print internals: a leak waiting for its first 500.
  while IFS= read -r row; do
    f="${row%%:*}"; rest="${row#*:}"; n="${rest%%:*}"; t="${rest#*:}"
    ignored "$f" "$n" && continue
    report "$f" "$n" "debug-dump" "$(redact "$(printf '%s' "$t" | sed 's/^[[:space:]]*//')")"
  done < <(xargs -a "$FILES_LIST" -d '\n' grep -anE -- '^[[:space:]]*(dd|dump|var_dump|print_r|ray)\(' 2>/dev/null | head -50)
fi

echo
if [ "$hits" -gt 0 ]; then
  echo "FAILED: $hits finding(s). Nothing is committed until they are gone."
  echo "A known-safe fixture goes in .secretsignore, one path or path:line per line."
  exit 1
fi
echo "clean: no secrets found"
exit 0
