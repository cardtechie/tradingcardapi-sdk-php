#!/usr/bin/env bash

# Release Validation checks for PRs and merge-queue runs into main.
# Called by .github/workflows/changelog-check.yml; regression-tested by
# build/check-release-requirements.test.sh.
#
# Version sections in CHANGELOG.md are written after merge, by
# build/commit-changelog-back.sh in build-release.yml (#406). So a change into
# main must NOT add its own `## [X.Y.Z]` section, and must not remove or rename
# an existing one: build/version.sh reads the newest heading, and the
# commit-back's resume check matches on it. Editing a released section's
# CONTENT stays allowed (docs/RELEASING.md -> Rollback fixes bad notes that way).
#
# Environment:
#   EVENT_NAME   github.event_name (pull_request or merge_group)
#   BASE_REF     base branch; on merge_group this is
#                github.event.merge_group.base_ref (refs/heads/main), on
#                pull_request github.base_ref (main). A refs/heads/ prefix is
#                stripped. (#473)
#   PR_HEAD_REF  head ref, for the log line only
#   PR_AUTHOR    pull request author login; empty on merge_group
#   DIFF_BASE    ref the CHANGELOG diff is taken against (default origin/main)
#   SKIP_FETCH   set to 1 to skip `git fetch origin main` (harness use)

set -euo pipefail

EVENT_NAME="${EVENT_NAME:-}"
BASE_REF="${BASE_REF:-}"
PR_HEAD_REF="${PR_HEAD_REF:-}"
PR_AUTHOR="${PR_AUTHOR:-}"
DIFF_BASE="${DIFF_BASE:-origin/main}"
SKIP_FETCH="${SKIP_FETCH:-0}"

BASE_BRANCH="${BASE_REF#refs/heads/}"
BOT_LOGIN="cardtechie-ops-bot[bot]"

echo "🔍 Validating release requirements (event ${EVENT_NAME:-unknown}, $PR_HEAD_REF → ${BASE_BRANCH:-<none>}, author ${PR_AUTHOR:-<none>})..."
echo ""

# A merge_group run always has a base. An empty one means the payload changed
# shape; fail closed rather than skip the check and let the commit reach main
# unvalidated (#473).
if [ "$EVENT_NAME" = "merge_group" ] && [ -z "$BASE_BRANCH" ]; then
    echo "❌ merge_group run with no base branch (merge_group.base_ref is empty)."
    echo "   Refusing to skip release validation."
    exit 1
fi

VALIDATION_FAILED=false

# The cardtechie-ops-bot App is exempt on pull_request events: its commit-back
# is the one writer of version sections. That commit is pushed directly to
# main and never travels through the merge queue, so the exemption does not
# apply on merge_group, where there is no pull request author anyway (#473).
RUN_VERSION_CHECK=false
if [ "$BASE_BRANCH" = "main" ]; then
    if [ "$EVENT_NAME" = "merge_group" ] || [ "$PR_AUTHOR" != "$BOT_LOGIN" ]; then
        RUN_VERSION_CHECK=true
    fi
fi

if [ "$RUN_VERSION_CHECK" = true ]; then
    if [ "$SKIP_FETCH" != "1" ]; then
        git fetch --no-tags origin main
    fi
    CHANGELOG_DIFF=$(git diff "${DIFF_BASE}...HEAD" -- CHANGELOG.md)
    ADDED_SECTIONS=$(printf '%s\n' "$CHANGELOG_DIFF" \
        | grep -E '^\+## \[[0-9]+\.[0-9]+\.[0-9]+\]' || true)
    REMOVED_SECTIONS=$(printf '%s\n' "$CHANGELOG_DIFF" \
        | grep -E '^-## \[[0-9]+\.[0-9]+\.[0-9]+\]' || true)
    if [ -n "$ADDED_SECTIONS" ]; then
        echo "❌ This change adds a version section to CHANGELOG.md:"
        printf '   %s\n' "${ADDED_SECTIONS//+## /## }"
        echo "   Version sections are written after merge by build-release.yml"
        echo "   (build/commit-changelog-back.sh). Remove the section and add a"
        echo "   changelog.d/<issue>-<type>.md fragment instead (see changelog.d/README.md)."
        VALIDATION_FAILED=true
    fi
    if [ -n "$REMOVED_SECTIONS" ]; then
        echo "❌ This change removes or renames a released version heading in CHANGELOG.md:"
        printf '   %s\n' "${REMOVED_SECTIONS//-## /## }"
        echo "   build/version.sh and the release commit-back key on these headings."
        echo "   Restore the heading; edit the section's content instead if the notes are wrong."
        VALIDATION_FAILED=true
    fi
    if [ -z "$ADDED_SECTIONS" ] && [ -z "$REMOVED_SECTIONS" ]; then
        echo "✅ No hand-written or removed version section in CHANGELOG.md"
    fi
else
    echo "ℹ️  Version-section check skipped (event ${EVENT_NAME:-unknown}, base ${BASE_BRANCH:-<none>}, author ${PR_AUTHOR:-<none>})"
fi

# Verify composer.json does NOT have hardcoded version (to prevent Packagist issues)
if grep -q '"version"' composer.json; then
    echo "❌ Hardcoded version found in composer.json"
    echo "   Remove the 'version' field to prevent Packagist publishing issues"
    echo "   Versions are managed through git tags, not composer.json"
    VALIDATION_FAILED=true
else
    echo "✅ No hardcoded version in composer.json (managed by git tags)"
fi

echo ""
if [ "$VALIDATION_FAILED" = true ]; then
    echo "📚 See docs/RELEASING.md for the release process."
    echo "❌ Validation failed - please address the issues above"
    exit 1
fi
echo "✅ All validation checks passed!"
