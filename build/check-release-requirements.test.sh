#!/usr/bin/env bash

# Regression harness for build/check-release-requirements.sh (issue #473).
#
# The script backs the Release Validation workflow (changelog-check.yml). Before
# #473 it read only github.base_ref, which is empty on merge_group events, so the
# version-section check was silently skipped for every merge-queue commit into
# main. These cases pin the merge_group behaviour (base derived from
# merge_group.base_ref, no bot exemption, fail closed on an empty base) and the
# existing pull_request behaviour.
#
# Each case stands up a throwaway git repo (mktemp -d) holding a CHANGELOG.md and
# composer.json on a `base` branch, applies the case's change on top, and runs the
# script from inside it with DIFF_BASE=base and SKIP_FETCH=1, so no remote is
# needed. All temp repos live under one base dir that is removed on exit.
#
# Run locally with `bash build/check-release-requirements.test.sh` or
# `make test-release-requirements`. Exits non-zero if any assertion fails.

set -euo pipefail

SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
CHECK_SH="$SCRIPT_DIR/check-release-requirements.sh"

if [[ ! -f "$CHECK_SH" ]]; then
    echo "ERROR: cannot find check-release-requirements.sh next to this harness ($CHECK_SH)" >&2
    exit 2
fi

PASS=0
FAIL=0
BOT="cardtechie-ops-bot[bot]"

TMP_ROOT=$(mktemp -d "${TMPDIR:-/tmp}/release-req-test.XXXXXX")
cleanup() { rm -rf "$TMP_ROOT"; }
trap cleanup EXIT

# Create a repo whose `base` branch holds a released CHANGELOG and a clean
# composer.json, with HEAD checked out on a work branch off it. Runs inside
# $( ), where errexit is not inherited under bash 3.2, so chain explicitly.
new_repo() {
    local dir
    dir=$(mktemp -d "$TMP_ROOT/repo.XXXXXX") &&
    git -C "$dir" init -q &&
    git -C "$dir" config user.email "test@example.com" &&
    git -C "$dir" config user.name "release-req test" &&
    git -C "$dir" config commit.gpgsign false &&
    printf '# Changelog\n\n## [Unreleased]\n\n## [0.3.0] - 2026-01-01\n\n- Something.\n' > "$dir/CHANGELOG.md" &&
    printf '{\n    "name": "cardtechie/tradingcardapi-sdk-php"\n}\n' > "$dir/composer.json" &&
    git -C "$dir" add -A &&
    git -C "$dir" commit -q -m base &&
    git -C "$dir" branch base &&
    git -C "$dir" checkout -q -b work || return 1
    printf '%s' "$dir"
}

commit_all() { git -C "$1" add -A && git -C "$1" commit -q -m "${2:-change}"; }

add_section() {
    printf '# Changelog\n\n## [Unreleased]\n\n## [9.9.9] - 2026-02-02\n\n- Hand-written.\n\n## [0.3.0] - 2026-01-01\n\n- Something.\n' > "$1/CHANGELOG.md"
    commit_all "$1" "add section"
}

remove_section() {
    printf '# Changelog\n\n## [Unreleased]\n\n- Something.\n' > "$1/CHANGELOG.md"
    commit_all "$1" "remove section"
}

edit_content() {
    printf '# Changelog\n\n## [Unreleased]\n\n## [0.3.0] - 2026-01-01\n\n- Something, corrected.\n' > "$1/CHANGELOG.md"
    commit_all "$1" "edit content"
}

# run_check <repo> <event> <base-ref> <author>; sets OUT and RC.
run_check() {
    RC=0
    OUT=$( cd "$1" && EVENT_NAME="$2" BASE_REF="$3" PR_AUTHOR="$4" PR_HEAD_REF="work" \
        DIFF_BASE=base SKIP_FETCH=1 bash "$CHECK_SH" 2>&1 ) || RC=$?
}

assert_rc() {
    local label="$1" expected="$2"
    if [[ "$RC" == "$expected" ]]; then
        PASS=$((PASS + 1)); echo "PASS: $label"
    else
        FAIL=$((FAIL + 1)); echo "FAIL: $label (expected exit $expected, got $RC)"
        printf '%s\n' "$OUT" | sed 's/^/    | /'
    fi
}

assert_out() {
    local label="$1" needle="$2"
    if [[ "$OUT" == *"$needle"* ]]; then
        PASS=$((PASS + 1)); echo "PASS: $label"
    else
        FAIL=$((FAIL + 1)); echo "FAIL: $label (output lacks: $needle)"
        printf '%s\n' "$OUT" | sed 's/^/    | /'
    fi
}

# --- merge_group into main ---------------------------------------------------
repo=$(new_repo); add_section "$repo"
run_check "$repo" merge_group refs/heads/main ""
assert_rc "merge_group main: added version section fails" 1
assert_out "merge_group main: added section is reported" "adds a version section"

repo=$(new_repo); remove_section "$repo"
run_check "$repo" merge_group refs/heads/main ""
assert_rc "merge_group main: removed version heading fails" 1
assert_out "merge_group main: removed heading is reported" "removes or renames"

repo=$(new_repo); edit_content "$repo"
run_check "$repo" merge_group refs/heads/main ""
assert_rc "merge_group main: content-only edit passes" 0
assert_out "merge_group main: version check actually ran" "No hand-written or removed version section"

repo=$(new_repo); add_section "$repo"
run_check "$repo" merge_group refs/heads/main "$BOT"
assert_rc "merge_group main: bot author gets no exemption" 1

run_check "$repo" merge_group "" ""
assert_rc "merge_group with empty base fails closed" 1
assert_out "merge_group empty base explains itself" "no base branch"

# --- pull_request ------------------------------------------------------------
repo=$(new_repo); add_section "$repo"
run_check "$repo" pull_request main "someone"
assert_rc "pull_request main: added section fails for a human author" 1

run_check "$repo" pull_request main "$BOT"
assert_rc "pull_request main: bot author is exempt" 0
assert_out "pull_request main: bot exemption logs a skip" "Version-section check skipped"

run_check "$repo" pull_request develop "someone"
assert_rc "pull_request develop: version check skipped" 0
assert_out "pull_request develop: skip is logged" "Version-section check skipped"

# --- composer.json version field ---------------------------------------------
repo=$(new_repo)
printf '{\n    "name": "cardtechie/tradingcardapi-sdk-php",\n    "version": "1.0.0"\n}\n' > "$repo/composer.json"
commit_all "$repo" "hardcode version"
run_check "$repo" merge_group refs/heads/main ""
assert_rc "hardcoded composer.json version fails" 1
assert_out "hardcoded composer.json version is reported" "Hardcoded version found"

# --- summary -----------------------------------------------------------------
echo ""
echo "-----------------------------------------"
printf '%d passed, %d failed\n' "$PASS" "$FAIL"

if [[ "$FAIL" -gt 0 ]]; then
    exit 1
fi
exit 0
