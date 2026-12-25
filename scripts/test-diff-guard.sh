#!/usr/bin/env bash
# Fails when a diff deletes or weakens tests.
#
#   scripts/test-diff-guard.sh [base-ref]     default base: origin/main
#
# What it catches: removed test bodies, newly skipped tests, and the common
# suppressions that turn CI green without fixing anything. A tripwire, not a proof.
# Read the diff yourself for anything it flags.

set -uo pipefail

BASE="${1:-origin/main}"

# Refuse to run outside a repository, and never report "clean" when git itself
# failed: a broken object store made this script print "no diff" and exit 0,
# which is the worst possible answer.
if ! git rev-parse --git-dir >/dev/null 2>&1; then
  echo "test-diff-guard: FAILED - not inside a git repository"
  exit 1
fi

if ! git rev-parse --verify "$BASE" >/dev/null 2>&1; then
  echo "test-diff-guard: FAILED - base ref $BASE does not exist"
  exit 1
fi

# Compare the index and the working tree against the base, not HEAD against the
# base: uncommitted work is exactly what a reviewer needs to see.
CODE_PATHS=(app resources routes database tests config)
if ! DIFF="$(git diff --unified=0 "$BASE" -- "${CODE_PATHS[@]}")"; then
  echo "test-diff-guard: FAILED - git diff could not read the repository"
  exit 1
fi

if [ -z "$DIFF" ]; then
  echo "test-diff-guard: no changes against $BASE"
  exit 0
fi

fail=0
report() { printf '  %s\n' "$1"; fail=1; }

echo "test-diff-guard: checking diff against $BASE"

# 1. Removed test declarations.
removed_tests="$(printf '%s\n' "$DIFF" | grep -E '^-' | grep -Ev '^---' \
  | grep -Ei '^\-\s*(it|test|specify|public function|func Test|def test_|@Test|#\[Test\])' || true)"
if [ -n "$removed_tests" ]; then
  echo "FAIL: test declarations removed:"
  report "$removed_tests"
fi

# 2. Newly skipped tests.
added_skips="$(printf '%s\n' "$DIFF" | grep -E '^\+' | grep -Ev '^\+\+\+' \
  | grep -Ei '\.skip\(|xit\(|xdescribe\(|markTestSkipped|pytest\.mark\.skip|t\.Skip\(|@Ignore|@Disabled|\.only\(' || true)"
if [ -n "$added_skips" ]; then
  echo "FAIL: tests skipped or focused:"
  report "$added_skips"
fi

# 3. Weakened assertions.
added_weak="$(printf '%s\n' "$DIFF" | grep -E '^\+' | grep -Ev '^\+\+\+' \
  | grep -Ei 'assertNotNull|assertTrue\(true|toBeDefined\(\)|toBeTruthy\(\)|assertIsNotNone|expect\(.*\)\.not\.toBeNull' || true)"
if [ -n "$added_weak" ]; then
  echo "WARN: weak assertions added, read each one:"
  report "$added_weak"
fi

# 4. Suppressions.
added_suppress="$(printf '%s\n' "$DIFF" | grep -E '^\+' | grep -Ev '^\+\+\+' \
  | grep -Ei '\|\| true|continue-on-error:\s*true|--no-verify|set \+e|2>/dev/null\s*\|\|\s*true|catch\s*\(\s*\)\s*\{\s*\}|@phpstan-ignore|# noqa|eslint-disable' || true)"
if [ -n "$added_suppress" ]; then
  echo "FAIL: suppressions added:"
  report "$added_suppress"
fi

# 5. Retry and sleep in tests.
added_flake="$(printf '%s\n' "$DIFF" | grep -E '^\+' | grep -Ev '^\+\+\+' \
  | grep -Ei 'sleep\([0-9]|waitForTimeout|\.retry\(|retry:\s*[0-9]' || true)"
if [ -n "$added_flake" ]; then
  echo "WARN: sleeps or retries added, check they are not masking a race:"
  report "$added_flake"
fi

if [ "$fail" -ne 0 ]; then
  echo
  echo "test-diff-guard: FAILED. Read the diff and justify each line in the PR, or revert it."
  exit 1
fi

echo "test-diff-guard: passed"
