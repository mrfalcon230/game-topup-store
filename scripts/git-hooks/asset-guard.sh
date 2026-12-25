#!/usr/bin/env bash
# Refuse any path that holds an asset we have no right to publish.
#
# Called by the pre-commit and pre-push hooks with the hook's name. The list
# below is the same one .gitignore keeps out of the tree; this is the second
# line, because `git add -f` walks straight past .gitignore.
set -u
cd "$(git rev-parse --show-toplevel)" || exit 1

PATTERNS=(
    'safari-assets/*'          # game assets we have no right to publish
    'public/game/*'
    '*.atlas'
    'public/img/brands/*'      # brand artwork and thumbnails
    'public/images/brand-cards/*'
    'public/images/hero-*'     # hero art built on game artwork
    'public/img/art/*'
    'docs/design/shots/*'      # screenshots of other shops
    'lang/*.json'              # Laravel JSON translations, except ar and en
)
ALLOW='^lang/(ar|en)\.json$'
hook_name="${1:-pre-push}"
zero='0000000000000000000000000000000000000000'

list_files() {
    if [ "$hook_name" = "pre-commit" ]; then
        git diff --cached --name-only --diff-filter=ACMR
        return 0
    fi

    local local_ref local_sha remote_ref remote_sha
    while read -r local_ref local_sha remote_ref remote_sha; do
        [ -n "${local_sha:-}" ] || continue
        [ "$local_sha" = "$zero" ] && continue
        if [ "${remote_sha:-$zero}" = "$zero" ]; then
            git ls-tree -r --name-only "$local_sha"
        else
            git diff --name-only --diff-filter=ACMR "$remote_sha" "$local_sha"
        fi
    done
}

blocked=0
while IFS= read -r f; do
    [ -n "$f" ] || continue
    printf '%s' "$f" | grep -Eq "$ALLOW" && continue
    for p in "${PATTERNS[@]}"; do
        case "$f" in
            $p) printf 'BLOCKED  %s\n' "$f" >&2; blocked=1; break ;;
        esac
    done
done < <(list_files)

if [ "$blocked" -ne 0 ]; then
    echo "these paths never ship: game assets, brand artwork, screenshots of other shops, atlases and Laravel JSON translations." >&2
    echo "keep them outside the repository, or in safari-assets/ and public/game/, which are ignored." >&2
    exit 1
fi

exit 0
