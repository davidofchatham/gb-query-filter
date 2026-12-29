#!/usr/bin/env bash
#
# query-filters — one-call runner: recycle lsphp, optionally seed, verify, render.
#
# Prints only FAIL lines, errors, and each stage's total, so a green run costs a
# few lines of output. For the full log of a stage, run that stage by hand (see
# README.md §Running it).
#
# The recycle comes first because the testbed serves the working copy: without
# it, renders can come from stale opcache while wp-cli reads fresh source.
#
# Usage, inside WSL or from Windows Git Bash, any working directory:
#   bash tools/fixtures/query-filters/run.sh [--seed] [--site <site>] [--env-root <path>]
# From Git Bash it relaunches itself inside WSL.
#
# Exit: 0 when every stage passed, 1 when any stage failed.
#
set -uo pipefail

case "$(uname -s)" in
	MINGW*|MSYS*)
		export MSYS_NO_PATHCONV=1
		script="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -W)/$(basename "${BASH_SOURCE[0]}")"
		exec wsl -e bash "$(wsl -e wslpath -a "${script}" | tr -d '\r')" "${@}" </dev/null
		;;
esac

SITE='testbed'
SEED=0
ENV_ROOT="${WP_LITESPEED_ROOT:-${HOME}/wp-litespeed}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

while [ ${#} -gt 0 ]; do
	case "${1}" in
		--seed)     SEED=1 ;;
		-s|--site)  shift; SITE="${1:-}" ;;
		--env-root) shift; ENV_ROOT="${1:-}" ;;
		-h|--help)  sed -n '12,14p' "${BASH_SOURCE[0]}"; exit 0 ;;
		*) echo "Unknown option: ${1}" >&2; exit 2 ;;
	esac
	shift
done

cd "${ENV_ROOT}" || { echo "env root not found: ${ENV_ROOT}" >&2; exit 2; }

failed=0
# stage <name> <command...>: run quietly, keep FAIL/error/total lines, record failure.
stage() {
	local name="${1}"
	shift
	local out rc
	echo "== ${name}"
	out=$("${@}" </dev/null 2>&1)
	rc=${?}
	printf '%s\n' "${out}" | grep -E 'FAIL|Error:|\[X\]|\[OK\]|Success:|passed'
	[ "${rc}" -eq 0 ] || { failed=1; echo "   ${name} exited ${rc}"; }
}

stage recycle bash ./bin/recycle-lsphp.sh
[ "${SEED}" -eq 1 ] && stage seed bash ./bin/seed.sh "${SITE}" query-filters
stage verify bash ./bin/wp.sh "${SITE}" eval-file /plugins/gb-query-filter/tools/fixtures/query-filters/verify.php
stage render bash "${HERE}/render-surface.sh" --site "${SITE}" --env-root "${ENV_ROOT}"

exit "${failed}"
