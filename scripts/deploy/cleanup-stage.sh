#!/usr/bin/env bash
set -euo pipefail

stage_root=${1:?Expected the exact staging directory}
[[ "$stage_root" == "$HOME"/.idolranking-staging-* &&
    "${stage_root##*/}" =~ ^\.idolranking-staging-[0-9a-f]{40}-[0-9a-f]{32}$ ]] \
    || { echo 'Unsafe staging directory name.' >&2; exit 1; }
[[ -d "$stage_root" && ! -L "$stage_root" ]] || exit 0
[[ "$(realpath -e -- "$stage_root")" == "$stage_root" ]] \
    || { echo 'Staging directory is not canonical.' >&2; exit 1; }
[[ "$(stat -c '%U:%a' -- "$stage_root")" == "$(id -un):700" ]] \
    || { echo 'Staging directory ownership or mode changed.' >&2; exit 1; }

exec 9>"$HOME/.idolranking-deploy/deploy.lock"
flock -n 9 || { echo 'A deployment is still active; staging was retained.' >&2; exit 1; }
if find "$stage_root" -type l -print -quit | grep -q .; then
    echo 'Staging contains a symlink; it was retained.' >&2
    exit 1
fi
for entry in "$stage_root"/* "$stage_root"/.[!.]*; do
    [[ -e "$entry" ]] || continue
    case "${entry##*/}" in
        build|images|fan-garden|favicon.ico|robots.txt|ads.txt|llms.txt|schema) ;;
        *) echo 'Staging contains an unexpected file; it was retained.' >&2; exit 1 ;;
    esac
done
rm -rf -- "$stage_root"
[[ ! -e "$stage_root" ]] || { echo 'Staging cleanup was incomplete.' >&2; exit 1; }
echo 'Private staging directory removed.'
