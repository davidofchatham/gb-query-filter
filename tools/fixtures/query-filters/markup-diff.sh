#!/usr/bin/env bash
#
# markup-diff — prove a refactor left the fixture pages' markup alone.
#
#   markup-diff.sh save      before the change: save every page
#   markup-diff.sh compare   after it: save them again and diff
#
# Cache-busting numbers and the page cache's timestamp comment are ignored.
# Testbed serves the working copy, so the copy on disk is what gets measured.
# Runs inside WSL or from Windows Git Bash, as run.sh does.
#
# Exit: 0 when saved or unchanged, 1 when a page differs, 2 on a bad call.
#
set -euo pipefail

case "$(uname -s)" in
	MINGW*|MSYS*)
		export MSYS_NO_PATHCONV=1
		script="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -W)/$(basename "${BASH_SOURCE[0]}")"
		exec wsl -e bash "$(wsl -e wslpath -a "${script}" | tr -d '\r')" "${@}" </dev/null
		;;
esac

SITE='testbed'
BASE='/tmp/gbqf-markup'
PAGES='targeting taxonomy buttons taxlist searchlabel applymode controls searchbutton casetarget presets acfmulti paging basics counts'

case "${1:-}" in
	save)    out="${BASE}/before" ;;
	compare) out="${BASE}/after"
		[ -d "${BASE}/before" ] || { echo "nothing saved: run 'markup-diff.sh save' first" >&2; exit 2; } ;;
	*)       echo "Usage: markup-diff.sh save|compare" >&2; exit 2 ;;
esac

cd "${WP_LITESPEED_ROOT:-${HOME}/wp-litespeed}"
bash ./bin/recycle-lsphp.sh >/dev/null
sleep 2
domain=$(docker compose exec -T litespeed \
	bash -c "sed -n '/^  member ${SITE} {/,/^  }/p' /usr/local/lsws/conf/httpd_config.conf | grep vhDomain | awk '{print \$2}'" \
	</dev/null | tr -d '\r' | cut -d, -f1)
[ -n "${domain}" ] || { echo "no vhost for site '${SITE}'" >&2; exit 2; }

# save <name> <path-and-query>
save() {
	local body
	body=$(bash ./bin/fetch.sh "${domain}/${2}" </dev/null) || { echo "fetch failed: ${2}" >&2; exit 2; }
	[ -n "${body}" ] || { echo "empty response: ${2}" >&2; exit 2; }
	printf '%s\n' "${body}" | sed -E 's/nocache=[0-9]+/nocache=N/g; s/<!-- Page cached by [^>]*-->//' >"${out}/${1}.html"
}

rm -rf "${out}"
mkdir -p "${out}"
for page in ${PAGES}; do
	save "${page}" "gbqf-${page}/"
done

# The controls page again with a value for every field, so selected states are compared.
query=''
for type in auto select radio buttons checkboxes text legacy dup; do
	for field in color note shape size finish style flag memo; do
		query="${query}&gbqf%5Bctl-${type}%5D%5Bmeta%5D%5Bgbqf_${field}%5D%5B%5D=red"
	done
done
save controls-filtered "gbqf-controls/?${query#&}"

count=$(find "${out}" -name '*.html' | wc -l)
if [ "${1}" = save ]; then
	echo "saved ${count} pages"
elif diff -rq "${BASE}/before" "${out}"; then
	echo "unchanged: ${count} pages"
else
	echo "see: diff -r ${BASE}/before ${out}"
	exit 1
fi
