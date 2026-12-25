#!/usr/bin/env bash
# Runs the merge gate locally, the same way CI should.
#
#   scripts/pr-gate.sh
#
# Override any step with an env var, or set it to "skip":
#   TEST_CMD="php artisan test --parallel" scripts/pr-gate.sh
#   SAST_CMD=skip scripts/pr-gate.sh
#
# Exit code 0 means every step passed. Anything else means do not merge.

set -uo pipefail
cd "$(git rev-parse --show-toplevel 2>/dev/null || echo .)"

BASE_REF="${BASE_REF:-origin/main}"
failed=()
ran=()

have() { command -v "$1" >/dev/null 2>&1; }

run_step() {
  local name="$1" cmd="$2"
  [ -z "$cmd" ] && return 0
  [ "$cmd" = "skip" ] && { printf 'SKIP  %s\n' "$name"; return 0; }
  printf 'RUN   %s: %s\n' "$name" "$cmd"
  if bash -c "$cmd"; then
    printf 'PASS  %s\n' "$name"; ran+=("$name")
  else
    printf 'FAIL  %s\n' "$name"; failed+=("$name")
  fi
}

# --- stack detection -------------------------------------------------------
if [ -f composer.json ]; then
  FMT_CMD="${FMT_CMD:-vendor/bin/pint --test}"
  LINT_CMD="${LINT_CMD:-vendor/bin/phpstan analyse --no-progress}"
  TYPECHECK_CMD="${TYPECHECK_CMD:-skip}"
  TEST_CMD="${TEST_CMD:-vendor/bin/pest --colors=never}"
  AUDIT_CMD="${AUDIT_CMD:-composer audit --locked}"
  MUTATION_CMD="${MUTATION_CMD:-skip}"
elif [ -f package.json ]; then
  FMT_CMD="${FMT_CMD:-npx prettier --check .}"
  LINT_CMD="${LINT_CMD:-npx eslint .}"
  TYPECHECK_CMD="${TYPECHECK_CMD:-npx tsc --noEmit}"
  TEST_CMD="${TEST_CMD:-npm test -- --run}"
  AUDIT_CMD="${AUDIT_CMD:-npm audit --audit-level=high}"
  MUTATION_CMD="${MUTATION_CMD:-skip}"
else
  FMT_CMD="${FMT_CMD:-skip}"; LINT_CMD="${LINT_CMD:-skip}"
  TYPECHECK_CMD="${TYPECHECK_CMD:-skip}"; TEST_CMD="${TEST_CMD:-skip}"
  AUDIT_CMD="${AUDIT_CMD:-skip}"; MUTATION_CMD="${MUTATION_CMD:-skip}"
fi

SECRET_CMD="${SECRET_CMD:-}"
[ -z "$SECRET_CMD" ] && have gitleaks && SECRET_CMD="gitleaks detect --no-banner --redact"

SAST_CMD="${SAST_CMD:-}"
[ -z "$SAST_CMD" ] && have semgrep && SAST_CMD="semgrep --config auto --error --quiet"

DIFFCOVER_CMD="${DIFFCOVER_CMD:-}"
[ -z "$DIFFCOVER_CMD" ] && have diff-cover && [ -f coverage.xml ] && \
  DIFFCOVER_CMD="diff-cover coverage.xml --compare-branch=$BASE_REF --fail-under=90"

TESTDIFF_CMD="${TESTDIFF_CMD:-scripts/test-diff-guard.sh $BASE_REF}"
[ -x scripts/test-diff-guard.sh ] || TESTDIFF_CMD="skip"

# A key the code asks for and the language files do not have shows the key
# itself on the screen, in every language, and no test notices.
TRANS_CMD="${TRANS_CMD:-php scripts/check-translations.php}"

# A JSON-LD block spelled out in a Blade template carries compiled PHP to the
# visitor, and the JSON still parses, so the test suite never sees it. This
# needs a running copy of the shop: PAGES_URL=http://127.0.0.1:8000.
PAGES_URL="${PAGES_URL:-}"
STRUCTURED_CMD="skip"
[ -n "$PAGES_URL" ] && STRUCTURED_CMD="python3 scripts/check-structured-data.py $PAGES_URL"

# --- steps ----------------------------------------------------------------
run_step "format"          "$FMT_CMD"
run_step "lint"            "$LINT_CMD"
run_step "typecheck"       "$TYPECHECK_CMD"
run_step "tests"           "$TEST_CMD"
run_step "test-diff-guard" "$TESTDIFF_CMD"
run_step "changed-coverage" "$DIFFCOVER_CMD"
run_step "mutation"        "$MUTATION_CMD"
run_step "dependency-audit" "$AUDIT_CMD"
run_step "secret-scan"     "$SECRET_CMD"
run_step "sast"            "$SAST_CMD"
run_step "translations"    "$TRANS_CMD"
run_step "structured-data" "$STRUCTURED_CMD"

echo
if [ ${#failed[@]} -gt 0 ]; then
  printf 'GATE FAILED: %s\n' "${failed[*]}"
  echo "Do not merge. Fix the code, not the check."
  exit 1
fi

if [ ${#ran[@]} -eq 0 ]; then
  echo "GATE FAILED: no step actually ran. A gate that checks nothing is not a pass."
  exit 1
fi

printf 'GATE PASSED: %s\n' "${ran[*]}"
echo "Paste this output in the PR."
