#!/usr/bin/env bash
#
# query-filters — render-level test harness for the TARGETING rule.
#
# This is the only place the rule is observable at all. wp-cli is structurally
# blind to it, and not by a little:
#
#   * `Targeting::register()` is called from the filter block's
#     render_callback. No render, no registered targets, so the gate
#     `should_apply_to_attributes()` sees an empty registry and declines every
#     loop. Under wp-cli that is indistinguishable from a working targeted mode
#     correctly declining an unclaimed loop.
#   * The decision itself runs inside `generateblocks_query_wp_query_args`,
#     which GB fires while rendering a `generateblocks/query` block. wp-cli
#     renders no blocks.
#
# So every assertion here is a string count against a real response body, and
# every one of them would pass vacuously against an empty body. Section 0
# proves the body is real before anything else runs.
#
# WHAT IT MEASURES. One page, four Query Loops over the same four posts,
# differing only in how a filter block claims them (see manifest.php). Each loop
# emits `<MARKER>::<post title>` per row, so the rendered row count per loop is
# a substring count and never an HTML parse.
#
# The search term is 'Bravo' throughout: it matches exactly one of the four
# fixture titles. A loop that filtered shows 1 row; a loop that did not shows 4.
# There is no third outcome, which is what makes an unexpected count worth
# stopping on rather than interpreting.
#
# BLUEPRINT v3 adds a second axis: field OWNERSHIP (sections 7-9). A Target
# carries not just which loop a block may touch but which FIELDS that block
# filters on, and the two custom fields split the posts 2/2 — so a field filter
# reads as 2 rows, distinguishable from both 4 (nothing applied) and 1 (the
# search). Sections 7 and 8 assert the owned field filters; section 9 asserts
# the unowned one does not, on a request that targeting cannot decline.
#
# CHARACTERIZATION, NOT SPECIFICATION. Sections 2 and 4 assert what the code
# currently does, and say so in their labels — they exist because
# `should_apply_to_attributes()` and `get_matched_target()` walk the same match
# chain separately and do not obviously agree. Section 4 is the one to read
# first: it is the case where the two disagreeing rules could combine to filter
# a loop that no filter block claims, which is security invariant 2 in
# CONTEXT.md and the subject of ADR-0001.
#
# Usage:
#   tools/fixtures/query-filters/render-surface.sh --site testbed
#
# Run from the wp-litespeed env root, or pass --env-root.
# Preconditions: query-filters seeded, gb-query-filter active, scope 'targeted'.
#
set -euo pipefail

# Git Bash (MSYS2) rewrites POSIX-looking args into Windows paths before exec,
# mangling container paths. Disable for this script. Same reason as smoke.sh.
export MSYS_NO_PATHCONV=1
export MSYS2_ARG_CONV_EXCL='*'

SITE=''
ENV_ROOT="${WP_LITESPEED_ROOT:-${HOME}/wp-litespeed}"
PASS=0
FAIL=0

ok(){   echo -e "  \033[32mPASS\033[0m ${*}"; PASS=$((PASS+1)); }
bad(){  echo -e "  \033[31mFAIL\033[0m ${*}"; FAIL=$((FAIL+1)); }
note(){ echo -e "  \033[36m ->  \033[0m${*}"; }
err(){  echo -e "\033[31m[X]\033[0m ${*}" >&2; exit 1; }

while [ ${#} -gt 0 ]; do
    case "${1}" in
        -s|--site)  shift; SITE="${1:-}" ;;
        --env-root) shift; ENV_ROOT="${1:-}" ;;
        -h|--help)  echo "Usage: render-surface.sh --site <site> [--env-root <path>]"; exit 0 ;;
        *) err "Unknown option: ${1}" ;;
    esac
    shift
done

[ -n "${SITE}" ]     || err "--site is required"
[ -d "${ENV_ROOT}" ] || err "env root not found: ${ENV_ROOT} (pass --env-root or set WP_LITESPEED_ROOT)"

cd "${ENV_ROOT}"

PAGE='gbqf-targeting'
M_CONTROL='GBQFX-CONTROL'
M_UNSCOPED='GBQFX-UNSCOPED'
M_SCOPED='GBQFX-SCOPED'
M_LEGACY='GBQFX-LEGACY'
M_CLASSMATCH='GBQFX-CLASSMATCH'   # v2
PAGING_PAGE='gbqf-paging'         # v4
M_PAGING='GBQFX-PAGING'

# Resolve the vhost domain from the OLS config, the same source bin/hosts.ps1
# and bin/smoke.sh read, so the URL can never drift from what OLS serves.
DOMAINS=$(docker compose exec -T litespeed \
    bash -c "sed -n '/^  member ${SITE} {/,/^  }/p' /usr/local/lsws/conf/httpd_config.conf | grep vhDomain | awk '{print \$2}'" \
    2>/dev/null | tr -d '\r' || true)
[ -n "${DOMAINS}" ] || err "no vhost for site '${SITE}'"
# shellcheck disable=SC2206
DOMAIN_ARR=(${DOMAINS//,/ })
MAIN="${DOMAIN_ARR[0]}"

# ALL http goes through a container curl, never the host's. Windows curl is
# built against schannel: it ignores --cacert, fails --resolve outright, and
# returns EMPTY OUTPUT rather than an error — which here would read as "zero
# rows rendered" and turn every count assertion into a confident wrong answer.
#
# --network host is required, not incidental: --resolve points at 127.0.0.1,
# which inside a bare container is the container itself.
#
# -k deliberate: this tests rendered output, not certificate trust.
CURL_IMG='curlimages/curl:latest'
NONCE="qf-$$"

# opcache: this container runs opcache.revalidate_freq=120, and it is
# asymmetric in the worst way — opcache.enable_cli=Off, so wp-cli reads fresh
# source while a request inside the window is served by the previous bytecode.
# A CLI check and an HTTP check of the same edit can disagree, with the CLI
# correct and the render stale. Recycle rather than hope 120s elapsed.
echo ""
echo "recycling lsphp workers (defeats opcache.revalidate_freq=120)"
bash ./bin/recycle-lsphp.sh || err "could not recycle lsphp workers — renders may be from pre-edit bytecode"
sleep 2

# fetch <query-string> [page-slug]  — empty query for the unfiltered page.
fetch(){
    local qs="${1:-}"
    local url="https://${MAIN}/${2:-${PAGE}}/?nocache=${NONCE}"
    [ -n "${qs}" ] && url="${url}&${qs}"
    docker run --rm --network host "${CURL_IMG}" \
        -sS -k --resolve "${MAIN}:443:127.0.0.1" "${url}" 2>/dev/null
}

# rows <body> <marker>  — how many rows that loop rendered.
#
# `|| true` is load-bearing, not defensive noise. Under `set -o pipefail` a grep
# that matches NOTHING fails the whole pipeline, and `set -e` then kills the
# script inside the command substitution — so a loop filtered to zero rows would
# abort the harness instead of reporting 0. That is the single most interesting
# outcome this file can measure, and without this it is the one outcome it
# cannot survive.
rows(){
    # -o + wc, not grep -c: -c counts matching LINES, and the rendered rows are
    # not reliably one per line.
    printf '%s' "${1}" | grep -o "${2}::" | wc -l | tr -d ' ' || true
}

# expect <body> <marker> <n> <label>
expect(){
    local got; got=$(rows "${1}" "${2}")
    if [ "${got}" = "${3}" ]; then
        ok "${4} (${got} row(s))"
    else
        bad "${4} — expected ${3} row(s), got ${got}"
    fi
}

# ---------------------------------------------------------------------------
# 0. Preconditions.
#
# Hard-abort, not FAIL: a bad body invalidates the whole run rather than
# producing one bad result, and every count assertion below would otherwise
# pass or fail for reasons that have nothing to do with targeting.
# ---------------------------------------------------------------------------
echo ""
echo "0. preconditions (site: ${SITE}, domain: ${MAIN}, page: /${PAGE}/)"

BASE=$(fetch || true)
[ -n "${BASE}" ] || err "empty response for /${PAGE}/ — check --network host and that the stack is up."

case "${BASE}" in
    *'</html>'*) ok "response is a complete HTML document ($(printf '%s' "${BASE}" | wc -c) bytes)" ;;
    *) err "response is not complete HTML — refusing to count rows in a truncated body" ;;
esac

# All four loops must render all four posts with no filter applied. If any loop
# is short here, the fixture is wrong and every later count is uninterpretable.
for pair in "${M_CONTROL}:control" "${M_UNSCOPED}:unscoped" "${M_SCOPED}:scoped" "${M_LEGACY}:legacy" "${M_CLASSMATCH}:classmatch"; do
    marker="${pair%%:*}"; name="${pair##*:}"
    n=$(rows "${BASE}" "${marker}")
    [ "${n}" = "4" ] || err "loop '${name}' rendered ${n} rows unfiltered, expected 4 — reseed the blueprint (v2+) before trusting anything below."
done
ok 'all five loops render 4 rows with no filter params'

# The filter form itself must be on the page, or the unscoped/scoped sections
# are testing a page with no filter blocks on it.
case "${BASE}" in
    *'gbqf-query-filter-block'*) ok 'filter blocks rendered' ;;
    *) err 'no .gbqf-query-filter-block in the response — the filter blocks did not render, so no target was ever registered' ;;
esac

# ---------------------------------------------------------------------------
# 1. Scoped targeting — the happy path.
#
# Establishes that filtering works at all on this stack. If this section fails,
# nothing below distinguishes "correctly declined" from "plugin is inert", and
# sections 2 and 4 both go green for the wrong reason.
# ---------------------------------------------------------------------------
echo ""
echo "1. scoped filter block, scoped params (the happy path)"

SCOPED=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bsearch%5D=Bravo' || true)
[ -n "${SCOPED}" ] || err 'empty response for the scoped request'

expect "${SCOPED}" "${M_SCOPED}"     1 'scoped loop filters on its own scoped params'
expect "${SCOPED}" "${M_CONTROL}"    4 'control loop untouched by another loop scoped params'
expect "${SCOPED}" "${M_UNSCOPED}"   4 'unscoped loop untouched by another loop scoped params'
expect "${SCOPED}" "${M_LEGACY}"     4 'legacy loop untouched by another loop scoped params'
expect "${SCOPED}" "${M_CLASSMATCH}" 4 'classmatch loop untouched by another loop scoped params'

# ---------------------------------------------------------------------------
# 2. Unscoped filter block, flat params — CHARACTERIZATION.
#
# A filter block with targetId '' registers under the key ''. The gate resolves
# a Query Loop to a non-empty id (htmlAttributes.id, anchor, or the
# reconstructed 'gb-query-{uniqueId}'), and no non-empty id can equal ''. So the
# flat mode CONTEXT.md documents ('?gbqf_search=kw', backward-compatible) may
# have no loop it can reach under the default targeted scope.
#
# Whichever way this lands it is worth pinning: 4 rows means the flat URL
# convention and the flat form field names Blocks renders are a dead path;
# 1 row means some route reaches the loop and the gate is wider than reading the
# source suggests.
# ---------------------------------------------------------------------------
echo ""
echo "2. unscoped filter block, flat params (characterization)"

FLAT=$(fetch 'gbqf_search=Bravo' || true)
[ -n "${FLAT}" ] || err 'empty response for the flat request'

n_uns=$(rows "${FLAT}" "${M_UNSCOPED}")
if [ "${n_uns}" = "4" ]; then
    ok "unscoped loop NOT filtered by flat params (4 rows) — flat mode is inert under targeted scope"
    note "consistent with ADR-0001, but the flat param convention and the flat"
    note "field names Blocks renders for an unscoped block are then unreachable."
elif [ "${n_uns}" = "1" ]; then
    ok "unscoped loop IS filtered by flat params (1 row) — flat mode reaches the loop"
else
    bad "unscoped loop rendered ${n_uns} rows on flat params — expected 4 (inert) or 1 (filtered)"
fi

expect "${FLAT}" "${M_CONTROL}"    4 'control loop untouched by flat params'
expect "${FLAT}" "${M_SCOPED}"     4 'scoped loop untouched by flat params (it reads its own namespace)'
expect "${FLAT}" "${M_CLASSMATCH}" 4 'classmatch loop untouched by flat params'

# ---------------------------------------------------------------------------
# 3. Scoped params naming a loop that no filter block targets.
#
# Invariant 2, attacked directly: hand-crafted params for a namespace nothing
# registered. Must change nothing anywhere.
# ---------------------------------------------------------------------------
echo ""
echo "3. scoped params for an unregistered target (invariant 2)"

FORGED=$(fetch 'gbqf%5Bgbqf-loop-control%5D%5Bsearch%5D=Bravo' || true)
[ -n "${FORGED}" ] || err 'empty response for the forged request'

expect "${FORGED}" "${M_CONTROL}"    4 'control loop ignores params forged in its own name'
expect "${FORGED}" "${M_UNSCOPED}"   4 'unscoped loop ignores forged params'
expect "${FORGED}" "${M_SCOPED}"     4 'scoped loop ignores forged params'
expect "${FORGED}" "${M_LEGACY}"     4 'legacy loop ignores forged params'
expect "${FORGED}" "${M_CLASSMATCH}" 4 'classmatch loop ignores forged params'

# ---------------------------------------------------------------------------
# 4. Legacy gbqf-target-* class on an UNCLAIMED loop — the one that matters.
#
# `should_apply_to_attributes()` returns true for any loop whose class contains
# 'gbqf-target-', with no check that a filter block registered that name.
# `get_matched_target()` has no such rule, so it falls through to the unscoped
# '' entry — which the unscoped filter block on this page has registered — and
# hands back scoped=false. Params then reads the FLAT namespace.
#
# If those two combine, a loop that no filter block claims is filtered by flat
# URL params. That is exactly what security invariant 2 forbids, so this
# section is the reason the whole blueprint exists.
#
# The legacy loop here carries `gbqf-target-orphan`. Nothing registers 'orphan'.
# ---------------------------------------------------------------------------
echo ""
echo "4. legacy gbqf-target-* class, flat params (invariant 2 — the divergence)"

n_leg=$(rows "${FLAT}" "${M_LEGACY}")
if [ "${n_leg}" = "4" ]; then
    ok "legacy-class loop NOT filtered by flat params (4 rows) — invariant 2 holds"
elif [ "${n_leg}" = "1" ]; then
    bad "legacy-class loop WAS filtered by flat params (1 row) — a loop no filter block claims was filtered via the URL. Invariant 2 (CONTEXT.md) violated; see ADR-0001."
    note 'something is claiming this loop that should not be. Historically (pre-0.4.0)'
    note "a gate accepted any 'gbqf-target-' class without checking that a filter"
    note 'block had registered that name; the rule was removed in 0.4.0. Check the'
    note 'match rules in Targeting::match() — a loop is claimed only by a REGISTERED'
    note 'HTML id or a REGISTERED target name appearing as one of its classes.'
else
    bad "legacy-class loop rendered ${n_leg} rows — expected 4 (held) or 1 (violated)"
fi

# Same class, but with the unscoped filter block's registration as the only ''
# entry: re-run without ANY gbqf param to be sure section 4's result is caused
# by the params and not by the class alone.
expect "${BASE}" "${M_LEGACY}" 4 'legacy-class loop unaffected with no params present'

# ---------------------------------------------------------------------------
# 5. Scoped match by CLASS, where the loop id differs from the target name.
#    (blueprint v2)
#
# The filter block registers targetId 'gbqf-alias' and renders its form fields
# as gbqf[gbqf-alias][...]. The loop matches because 'gbqf-alias' is one of its
# classes — but the loop's own HTML id is 'gbqf-loop-classmatch'.
#
# So the two identities diverge, and which one is handed to Params decides
# whether the filter works: the matched TARGET KEY ('gbqf-alias') reads the
# namespace the form actually writes; the LOOP's id reads
# gbqf[gbqf-loop-classmatch][...], which nothing ever writes.
#
# Every section above matches by id, where the two are equal, so this is the
# first assertion that can tell them apart. Written before the answer was known.
#
# 4 rows here is NOT "correctly declined" — the loop IS claimed, by class, and
# section 0 already proved it renders. 4 rows means claimed-but-unfiltered.
# ---------------------------------------------------------------------------
echo ""
echo "5. scoped match by class, loop id differs from target name (v2)"

ALIAS=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bsearch%5D=Bravo' || true)
[ -n "${ALIAS}" ] || err 'empty response for the class-match request'

n_cm=$(rows "${ALIAS}" "${M_CLASSMATCH}")
if [ "${n_cm}" = "1" ]; then
    ok 'class-matched loop filters on its target scoped params (1 row)'
elif [ "${n_cm}" = "4" ]; then
    bad "class-matched loop NOT filtered (4 rows) — the loop is claimed by class but its scoped params did not reach it."
    note 'the Params scope is being taken from the LOOP id, not the matched target key:'
    note '  form writes gbqf[gbqf-alias][...], query reads gbqf[gbqf-loop-classmatch][...]'
    note 'look at whatever chooses the Params scope in Filters, and at Target::scope_id().'
    note '(No line reference on purpose: this pointed at a line number that later'
    note ' moved, which sent a reader to unrelated code.)'
else
    bad "class-matched loop rendered ${n_cm} rows — expected 1 (works) or 4 (namespace mismatch)"
fi

# Nothing else may move on this request.
expect "${ALIAS}" "${M_CONTROL}"  4 'control loop untouched by class-match params'
expect "${ALIAS}" "${M_SCOPED}"   4 'scoped loop untouched by class-match params'
expect "${ALIAS}" "${M_UNSCOPED}" 4 'unscoped loop untouched by class-match params'
expect "${ALIAS}" "${M_LEGACY}"   4 'legacy loop untouched by class-match params'

# ---------------------------------------------------------------------------
# 6. Accessibility of the rendered filter form (ADR-0003).
#
# Cheap to check here because the form is already in the body, and the a11y
# target is a hard gate on any control this plugin renders. Not a full audit —
# see FW-3 in docs/future-work.md.
# ---------------------------------------------------------------------------
echo ""
echo "6. filter form accessibility (ADR-0003, spot checks)"

# Matched by shape, not by literal id: control ids carry a per-block prefix
# (gbqf1_, gbqf2_, ...) so that three filter blocks on one page cannot collide.
# Which number this block gets depends on render order and is not the point —
# the uniqueness check further down is what holds the prefix to its job.
case "${BASE}" in
    *'<label for="gbqf'*'_search_input"'*) ok 'search input has an associated label' ;;
    *) bad 'search input label is not associated (no <label for="gbqf<n>_search_input">)' ;;
esac

# A <label> with no `for` and no wrapped control labels nothing.
#
# Through v2 this check was VACUOUS and said so: the defect is in the custom-field
# branches, and v1/v2 filter blocks enabled search only, so the branch never
# rendered and a zero count meant "not reached", not "sound". v3 seeds a Meta Box
# field and an ACF field, both as `select` — a single control with an id — so the
# branch is now genuinely exercised.
#
# STILL SCOPED, in a different place. v3 pins both fields to `select` on purpose
# (manifest.php `fields`). Radio/checkbox control types render a GROUP of inputs
# with no single labellable control, which is an unfixed and separate problem —
# see docs/design-history/targeting-module.md. Nothing
# below reaches those branches, and that is deliberate, not an oversight.
# (Numbered 5 through blueprint v1; renumbered to 6 in v2, when the class-match
# section took 5.)
case "${BASE}" in
    *'gbqf-filter-metabox'*) ok 'Meta Box filter control rendered (branch is reachable)' ;;
    *) bad 'no .gbqf-filter-metabox in the response — the Meta Box control did not render, so the checks below are vacuous' ;;
esac

case "${BASE}" in
    *'gbqf-filter-acf'*) ok 'ACF filter control rendered (branch is reachable)' ;;
    *) bad 'no .gbqf-filter-acf in the response — the ACF control did not render, so the checks below are vacuous' ;;
esac

# The Meta Box field renders as a single <select>, so its name comes from a
# <label for> pointing at the control's id.
case "${BASE}" in
    *'<label for="'*'mb_gbqf_color"'*) ok 'Meta Box select has an associated label' ;;
    *) bad 'Meta Box select label is not associated (no <label for="...mb_gbqf_color">)' ;;
esac

# The ACF field renders as a RADIO GROUP, which has no single control to point
# at — its name comes from role="group" + aria-labelledby instead. Different
# mechanism, different code path; a fixture rendering only selects never
# measures this one.
case "${BASE}" in
    *'role="group" aria-labelledby="'*'acf_gbqf_size_label"'*) ok 'ACF radio group is a named group (role=group + aria-labelledby)' ;;
    *) bad 'ACF radio group has no accessible name (no role="group" aria-labelledby="...acf_gbqf_size_label")' ;;
esac

bare=$(printf '%s' "${BASE}" | grep -o '<label>' | wc -l | tr -d ' ' || true)
if [ "${bare}" = "0" ]; then
    ok 'no bare <label> tags in the rendered form'
else
    bad "${bare} bare <label> tag(s) — neither for= nor an id an aria-labelledby points at"
fi

# EVERY id-reference on the page must resolve to EXACTLY ONE element.
#
# Not "at least one": a duplicate id is why this check exists. Control ids used
# to be fixed strings, so a page with three filter blocks emitted three elements
# with id="gbqf_search_input". A `for` then resolves to whichever comes first,
# which may be a control in a different filter form — the label is present,
# looks correct in the markup, and names the wrong thing. Asserting presence
# alone passed happily throughout that.
#
# Checks both reference kinds, since the two label mechanisms above use one
# each: `for` for single controls, `aria-labelledby` for groups.
check_refs(){
    local body="${1}" where="${2}" refs dangling duplicated ref n ref_count
    refs=$(printf '%s' "${body}" \
        | grep -o -E '(for|aria-labelledby)="gbqf[0-9]+_[^"]*"' \
        | sed -E 's/^[^"]*"//; s/"$//' | sort -u || true)

    if [ -z "${refs}" ]; then
        bad "${where}: no gbqf control id references found at all — the form did not render as expected"
        return
    fi

    dangling=0
    duplicated=0
    for ref in ${refs}; do
        n=$(printf '%s' "${body}" | grep -o "id=\"${ref}\"" | wc -l | tr -d ' ' || true)
        if [ "${n}" = "0" ]; then
            dangling=$((dangling+1))
            note "dangling: nothing carries id=\"${ref}\""
        elif [ "${n}" != "1" ]; then
            duplicated=$((duplicated+1))
            note "duplicate: ${n} elements carry id=\"${ref}\""
        fi
    done

    ref_count=$(printf '%s\n' "${refs}" | wc -l | tr -d ' ')

    [ "${dangling}" = "0" ] \
        && ok "${where}: every label reference resolves to a real control (${ref_count} checked)" \
        || bad "${where}: ${dangling} label reference(s) point at no element"

    [ "${duplicated}" = "0" ] \
        && ok "${where}: every referenced control id is unique on the page (${ref_count} checked)" \
        || bad "${where}: ${duplicated} control id(s) appear more than once — labels resolve ambiguously"
}

check_refs "${BASE}" 'targeting page'

# v5. Taxonomy fields, on their own page (blueprint v5): two filter blocks, one
# rendering every taxonomy control as a checkbox SET, the other as a SELECT.
#
# A checkbox set is a group of inputs, so its name has to come from
# role="group" + aria-labelledby; a select is one input, so its name comes from
# <label for>. These controls used to carry a bare <span> (sets) or an
# aria-label beside the span (selects), and the baseline audit found a screen
# reader announcing "GBQF Fixture, checkbox" with no "Categories". axe did not
# flag it — its checks do not know a heading-looking span is meant as a name.
#
# Three taxonomies per shape: category, post_tag and the extra one. All are
# rendered by one method now, but the id stem (cat / tag / tax_<slug>) is what
# each caller passes, so each is asserted by its own stem.
TAX_PAGE='gbqf-taxonomy'
TX=$(fetch '' "${TAX_PAGE}" || true)
[ -n "${TX}" ] || err "empty response for /${TAX_PAGE}/ — reseed the blueprint (v5+)."

echo "   taxonomy fields (page: /${TAX_PAGE}/)"

# count_re <body> <ERE>  — how many times the pattern occurs.
count_re(){
    printf '%s' "${1}" | grep -o -E "${2}" | wc -l | tr -d ' ' || true
}

# Branch reachable first: a stem that never rendered would make the checks
# below vacuous, and that is how an unseeded `department` would read.
for stem in cat tag tax_department; do
    n=$(count_re "${TX}" "gbqf[0-9]+_${stem}_[0-9]+\"")
    if [ "${n}" -gt 0 ]; then
        ok "taxonomy '${stem}' checkboxes rendered (${n})"
    else
        bad "taxonomy '${stem}' rendered no checkboxes — the branch is unreached (is core-structures seeded for department?)"
    fi

    n=$(count_re "${TX}" "role=\"group\" aria-labelledby=\"gbqf[0-9]+_${stem}_label\"")
    [ "${n}" = "1" ] \
        && ok "taxonomy '${stem}' checkbox set is a named group (role=group + aria-labelledby)" \
        || bad "taxonomy '${stem}' checkbox set: expected exactly 1 role=group + aria-labelledby, got ${n}"

    n=$(count_re "${TX}" "<label id=\"gbqf[0-9]+_${stem}_label\"")
    [ "${n}" = "1" ] \
        && ok "taxonomy '${stem}' group has its label element" \
        || bad "taxonomy '${stem}' group label: expected exactly 1 <label id=...>, got ${n}"

    n=$(count_re "${TX}" "<label for=\"gbqf[0-9]+_${stem}\"")
    [ "${n}" = "1" ] \
        && ok "taxonomy '${stem}' select has an associated label" \
        || bad "taxonomy '${stem}' select: expected exactly 1 <label for>, got ${n}"

    n=$(count_re "${TX}" "<select id=\"gbqf[0-9]+_${stem}\"")
    [ "${n}" = "1" ] \
        && ok "taxonomy '${stem}' select carries the id its label points at" \
        || bad "taxonomy '${stem}' select: expected exactly 1 <select id=...>, got ${n}"
done

# The visible text IS the name now; a second name beside it is the old shape.
# Scoped to <select>: the theme chrome on this page carries aria-labels of its own.
n=$(count_re "${TX}" '<select[^>]* aria-label=')
[ "${n}" = "0" ] \
    && ok 'no taxonomy control is named by aria-label (the visible label is the name)' \
    || bad "${n} aria-label attribute(s) on the taxonomy page — a control still named beside its visible text"

n=$(count_re "${TX}" '<span class="gbqf-filter-label"')
[ "${n}" = "0" ] \
    && ok 'no taxonomy heading is a bare <span class="gbqf-filter-label">' \
    || bad "${n} bare <span class=\"gbqf-filter-label\"> heading(s) — named by nothing"

n=$(count_re "${TX}" '<label>')
[ "${n}" = "0" ] \
    && ok 'no bare <label> tags on the taxonomy page' \
    || bad "${n} bare <label> tag(s) on the taxonomy page"

check_refs "${TX}" 'taxonomy page'

# v6. The `buttons` control, on its own page (blueprint v6): one filter block,
# Categories only, rendered as a group of native radios with a leading "Any".
#
# The block is seeded with deliberately dirty class attributes (leading dots,
# a stray quote and angle brackets); every assertion below is on what survives
# sanitizing. A page with no buttons group fails the first check by name, and a
# group that fell back to a select fails it too, so removing the rendering
# cannot read as a pass.
BTN_PAGE='gbqf-buttons'
BT=$(fetch '' "${BTN_PAGE}" || true)
[ -n "${BT}" ] || err "empty response for /${BTN_PAGE}/ — reseed the blueprint (v6+)."

echo "   buttons control (page: /${BTN_PAGE}/)"

n=$(count_re "${BT}" '<div class="gbqf-filter-buttons" role="group" aria-labelledby="gbqf[0-9]+_cat_label"')
[ "${n}" = "1" ] \
    && ok 'buttons: one named radio group (role=group + aria-labelledby)' \
    || bad "buttons: expected exactly 1 gbqf-filter-buttons role=group, got ${n} — is the control rendered (blueprint v6 seeded)?"

n=$(count_re "${BT}" "<label id=\"gbqf[0-9]+_cat_label\"")
[ "${n}" = "1" ] \
    && ok 'buttons: the group has its label element' \
    || bad "buttons: group label: expected exactly 1 <label id=...>, got ${n}"

n=$(count_re "${BT}" '<input type="radio" name="[^"]*" value="" ')
[ "${n}" = "1" ] \
    && ok 'buttons: "Any" is a radio with value=""' \
    || bad "buttons: expected exactly 1 \"Any\" radio with value=\"\", got ${n}"

# "Any" comes first in the group, and is the checked one with nothing selected.
n=$(count_re "${BT}" 'gbqf-filter-buttons"[^>]*><label[^>]*><input[^>]* value="" +checked')
[ "${n}" = "1" ] \
    && ok 'buttons: "Any" is first and checked when nothing is selected' \
    || bad "buttons: expected \"Any\" first and checked, got ${n}"

n=$(count_re "${BT}" '<input type="radio" name="[^"]*" value="[0-9]+"')
[ "${n}" -gt 0 ] \
    && ok "buttons: one radio per category term (${n})" \
    || bad 'buttons: no term radios rendered'

# One class box: the sanitized buttonClass goes on EVERY option label, the
# checked one included. The selected look is CSS only, so the markup carries no
# per-state class and no data attributes for a script to swap.
n=$(count_re "${BT}" 'data-gbqf-[a-z-]*class')
[ "${n}" = "0" ] \
    && ok 'buttons: no class data attributes' \
    || bad "buttons: expected no class data attributes (CSS-only selected state), got ${n}"

radios=$(count_re "${BT}" '<input type="radio"')
n=$(count_re "${BT}" '<label class="gbqf-filter-option gbqf-filter-button fx-btn evilx">')
{ [ "${n}" -gt 0 ] && [ "${n}" = "${radios}" ]; } \
    && ok "buttons: every option label carries the sanitized button class (${n} of ${radios})" \
    || bad "buttons: expected all ${radios} option labels to carry \"fx-btn evilx\", got ${n}"

n=$(count_re "${BT}" 'gbqf-filter-buttons"[^>]*><label class="gbqf-filter-option gbqf-filter-button fx-btn evilx"><input[^>]* value="" +checked')
[ "${n}" = "1" ] \
    && ok 'buttons: the checked option (Any) carries the same button class' \
    || bad "buttons: expected the checked \"Any\" label to carry \"fx-btn evilx\", got ${n}"

n=$(count_re "${BT}" '<button type="submit" class="fx-apply"')
[ "${n}" = "1" ] \
    && ok 'buttons: Apply takes the sanitized applyClass' \
    || bad "buttons: expected exactly 1 <button type=\"submit\" class=\"fx-apply\">, got ${n}"

n=$(count_re "${BT}" '<evil|<x>|evil"')
[ "${n}" = "0" ] \
    && ok 'buttons: no injected markup survived the class attributes' \
    || bad "buttons: ${n} injected-markup fragment(s) in the rendered classes"

check_refs "${BT}" 'buttons page'

# v7. The `taxonomies` attribute, on its own page (blueprint v7): one filter
# block whose list is [post_tag select, category buttons, an unregistered slug,
# category again], with the LEGACY attributes seeded to contradict it
# (categories and tags on, as checkbox sets).
#
# Each assertion pins one rule and would fail differently if that rule broke:
# order is the list's (tags first; the legacy order is categories first),
# control type is per taxonomy, the bad entries are dropped, and the legacy
# attributes are ignored once the list exists (any checkbox set means the
# fallback fired).
TL_PAGE='gbqf-taxlist'
TL=$(fetch '' "${TL_PAGE}" || true)
[ -n "${TL}" ] || err "empty response for /${TL_PAGE}/ — reseed the blueprint (v7+)."

echo ""
echo "   taxonomies attribute (page: /${TL_PAGE}/)"

order=$(printf '%s' "${TL}" | grep -o -E 'class="gbqf-filter-field gbqf-filter-(tags|categories)"' | sed -E 's/.*gbqf-filter-//; s/"//' | tr '\n' ' ')
[ "${order}" = 'tags categories ' ] \
    && ok 'taxonomies: rendered in list order (tags, then categories)' \
    || bad "taxonomies: expected order \"tags categories \", got \"${order}\""

n=$(count_re "${TL}" '<select id="gbqf[0-9]+_tag"')
[ "${n}" = 1 ] \
    && ok 'taxonomies: tags rendered as a select (per-taxonomy control type)' \
    || bad "taxonomies: expected 1 tags select, got ${n}"

n=$(count_re "${TL}" 'gbqf-filter-buttons" role="group" aria-labelledby="gbqf[0-9]+_cat_label"')
[ "${n}" = 1 ] \
    && ok 'taxonomies: categories rendered as a buttons group' \
    || bad "taxonomies: expected 1 categories buttons group, got ${n}"

n=$(count_re "${TL}" 'gbqf-filter-field gbqf-filter-categories"')
[ "${n}" = 1 ] \
    && ok 'taxonomies: a repeated slug renders one field' \
    || bad "taxonomies: expected exactly 1 categories field, got ${n}"

n=$(count_re "${TL}" 'gbqf-no-such-taxonomy|gbqf-filter-tax ')
[ "${n}" = 0 ] \
    && ok 'taxonomies: an unregistered slug renders nothing' \
    || bad "taxonomies: ${n} fragment(s) from an unregistered taxonomy"

n=$(count_re "${TL}" '<input type="checkbox"')
[ "${n}" = 0 ] \
    && ok 'taxonomies: legacy attributes ignored once the list exists (no checkbox set)' \
    || bad "taxonomies: ${n} checkbox(es) — the legacy fallback fired although \`taxonomies\` is present"

check_refs "${TL}" 'taxonomy-list page'

# v8. The search label, on its own page (blueprint v8): two search-only filter
# blocks, the first with `hideSearchLabel` unset (the upgrade case: an existing
# block omits the attribute), the second with it on. Issue #6, ADR-0003 "Visible
# labels by default".
#
# Counted across the page, so a visible-label block that kept its placeholder
# shows up as a second placeholder rather than hiding behind the opt-out block.
SL_PAGE='gbqf-searchlabel'
SL=$(fetch '' "${SL_PAGE}" || true)
[ -n "${SL}" ] || err "empty response for /${SL_PAGE}/ — reseed the blueprint (v8+)."

echo ""
echo "   search label (page: /${SL_PAGE}/)"

n=$(count_re "${SL}" '<label for="gbqf[0-9]+_search_input" class="gbqf-filter-label">Search</label>')
[ "${n}" = 1 ] \
    && ok 'search label: visible by default (block with the attribute unset)' \
    || bad "search label: expected 1 visible label, got ${n}"

n=$(count_re "${SL}" '<label for="gbqf[0-9]+_search_input" class="screen-reader-text">')
[ "${n}" = 1 ] \
    && ok 'search label: hidden only for the block that opted out' \
    || bad "search label: expected 1 screen-reader-only label, got ${n}"

n=$(count_re "${SL}" 'gbqf-filter-label">Search</label><input[^>]*placeholder=')
[ "${n}" = 0 ] \
    && ok 'search label: a visible label carries no placeholder' \
    || bad "search label: ${n} input(s) repeat a visible label as a placeholder"

n=$(count_re "${SL}" 'screen-reader-text">Search</label><input[^>]*placeholder="Search"')
[ "${n}" = 1 ] \
    && ok 'search label: the opt-out keeps the placeholder as its visible prompt' \
    || bad "search label: expected the hidden-label input to keep its placeholder, got ${n}"

check_refs "${SL}" 'search-label page'

# ---------------------------------------------------------------------------
# 7. Meta Box field filter through an ID-matched target. (blueprint v3)
#
# The scoped filter block owns exactly one Meta Box field, gbqf_color, and the
# fixture posts split 2/2 on it. So a working field filter shows 2 rows — a
# count that is neither 4 (no filter applied) nor 1 (the search count), which is
# what makes it unmistakable.
#
# This is the first assertion that a Target carries anything BEYOND a scope: the
# field list travels with the matched target, and get_meta_filters() is handed
# it rather than deriving one.
# ---------------------------------------------------------------------------
echo ""
echo "7. Meta Box field filter, id-matched target (v3)"

MB=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5Bgbqf_color%5D=red' || true)
[ -n "${MB}" ] || err 'empty response for the Meta Box field request'

expect "${MB}" "${M_SCOPED}"     2 'scoped loop filters on its owned Meta Box field'
expect "${MB}" "${M_CONTROL}"    4 'control loop untouched by a Meta Box field filter'
expect "${MB}" "${M_UNSCOPED}"   4 'unscoped loop untouched by a Meta Box field filter'
expect "${MB}" "${M_LEGACY}"     4 'legacy loop untouched by a Meta Box field filter'
expect "${MB}" "${M_CLASSMATCH}" 4 'classmatch loop untouched by another target Meta Box field'

# ---------------------------------------------------------------------------
# 8. ACF field filter through a CLASS-matched target. (blueprint v3)
#
# The same shape as 7, but on the block whose loop matches by CLASS — so the
# matched target key ('gbqf-alias') and the loop's own id
# ('gbqf-loop-classmatch') differ.
#
# Section 5 proved the SCOPE is taken from the target key. This proves the FIELD
# LISTS are too. They are separate reads off the same Target, and a fix that
# corrected one and not the other would pass section 5 and fail here: the loop
# would read the right namespace but be handed an empty acf_fields list, so
# gbqf_size would be skipped as unowned and the count would come back 4.
#
# gbqf_size splits the posts 2/2 as well, but across a DIFFERENT pair than
# gbqf_color — so 2 rows here cannot be the Meta Box filter having leaked.
# ---------------------------------------------------------------------------
echo ""
echo "8. ACF field filter, class-matched target (v3)"

ACF=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bmeta%5D%5Bgbqf_size%5D=large' || true)
[ -n "${ACF}" ] || err 'empty response for the ACF field request'

n_acf=$(rows "${ACF}" "${M_CLASSMATCH}")
if [ "${n_acf}" = "2" ]; then
    ok 'class-matched loop filters on its owned ACF field (2 rows)'
elif [ "${n_acf}" = "4" ]; then
    bad 'class-matched loop NOT filtered by its owned ACF field (4 rows)'
    note 'section 5 passing while this fails means the scope travels off the matched'
    note 'target key but the FIELD LISTS do not — look at what builds the Target and'
    note 'at what Filters passes to get_acf_filters().'
else
    bad "class-matched loop rendered ${n_acf} rows — expected 2 (works) or 4 (field list not carried)"
fi

expect "${ACF}" "${M_CONTROL}"  4 'control loop untouched by an ACF field filter'
expect "${ACF}" "${M_SCOPED}"   4 'scoped loop untouched by another target ACF field'
expect "${ACF}" "${M_UNSCOPED}" 4 'unscoped loop untouched by an ACF field filter'
expect "${ACF}" "${M_LEGACY}"   4 'legacy loop untouched by an ACF field filter'

# ---------------------------------------------------------------------------
# 9. FIELD OWNERSHIP — a block's own namespace does not grant it every field.
#     (blueprint v3)
#
# The ownership rule, and the reason it is not merely tidiness: a filter block
# declares which fields it filters on, and `Filters::get_meta_filters()` /
# `get_acf_filters()` skip any key not in that list. Without it, ANY meta key
# becomes filterable by anyone who can write a URL — including keys the site
# never meant to expose, on a loop the block legitimately owns. That is a
# narrower leak than invariant 2 but the same family, and it is the thing these
# two requests test.
#
# Both requests are well-formed and correctly scoped: they address a block's OWN
# namespace, so targeting cannot decline them. The only thing standing between
# them and a filtered result is the field list on the Target. 4 rows means the
# ownership check held; 2 means an unowned field filtered.
#
# The two blocks own disjoint fields (manifest.php `filter_blocks`), so each
# request asks a block to filter on precisely the field the OTHER block owns.
# ---------------------------------------------------------------------------
echo ""
echo "9. field ownership — unowned keys are ignored (v3)"

OWN_A=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5Bgbqf_size%5D=large' || true)
[ -n "${OWN_A}" ] || err 'empty response for the unowned-ACF-field request'

n_a=$(rows "${OWN_A}" "${M_SCOPED}")
if [ "${n_a}" = "4" ]; then
    ok 'scoped loop ignores gbqf_size — its block owns no ACF field (4 rows)'
else
    bad "scoped loop rendered ${n_a} rows for a field its block never declared — expected 4"
    note 'the ACF field list on the Target is being ignored, or a fallback is'
    note 'processing every key when the list is empty. An empty list must mean'
    note '"owns nothing", never "owns everything".'
fi

OWN_B=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bmeta%5D%5Bgbqf_color%5D=red' || true)
[ -n "${OWN_B}" ] || err 'empty response for the unowned-MetaBox-field request'

n_b=$(rows "${OWN_B}" "${M_CLASSMATCH}")
if [ "${n_b}" = "4" ]; then
    ok 'classmatch loop ignores gbqf_color — its block owns no Meta Box field (4 rows)'
else
    bad "classmatch loop rendered ${n_b} rows for a field its block never declared — expected 4"
    note 'same rule as above, on the Meta Box side.'
fi

# Nothing else may move on either request either.
expect "${OWN_A}" "${M_CONTROL}" 4 'control loop untouched by an unowned-field request'
expect "${OWN_B}" "${M_CONTROL}" 4 'control loop untouched by an unowned-field request (ACF side)'

# --- the arbitrary-key oracle -----------------------------------------------
#
# The two requests above use the OTHER block's declared field, so each lands on
# a block whose relevant ownership list is EMPTY. That only exercises the
# "declared nothing" path.
#
# This one is the case the security finding actually names, and it is a
# different code path: the scoped block declares a NON-EMPTY Meta Box list
# (gbqf_color), so the request gets past the empty-list early return and has to
# be rejected by the in_array() membership test instead.
#
# The key is `_gbqf_undeclared` — protected, registered by no integration,
# declared by no block, present on exactly one post. Before the fix this
# returned 1 row for the correct value and 0 for a wrong one, which is what made
# it a value oracle rather than merely untidy: the row count answers the
# question "does any post have this meta value?" for a visitor who was never
# meant to be able to ask.
#
# Both must be 4. Testing BOTH values matters — asserting only the correct one
# cannot tell "the key was ignored" (4) from "the key filtered and everything
# matched", and asserting only the wrong one cannot tell it from an empty result
# set for unrelated reasons.
echo ""
echo "   arbitrary undeclared protected key (the oracle this fix closed)"

ORACLE_HIT=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5B_gbqf_undeclared%5D=zulu' || true)
[ -n "${ORACLE_HIT}" ] || err 'empty response for the oracle (correct value) request'

ORACLE_MISS=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5B_gbqf_undeclared%5D=yankee' || true)
[ -n "${ORACLE_MISS}" ] || err 'empty response for the oracle (wrong value) request'

n_hit=$(rows "${ORACLE_HIT}" "${M_SCOPED}")
n_miss=$(rows "${ORACLE_MISS}" "${M_SCOPED}")

if [ "${n_hit}" = "4" ] && [ "${n_miss}" = "4" ]; then
    ok 'an undeclared protected meta key is ignored, right or wrong value (4/4 rows)'
elif [ "${n_hit}" != "${n_miss}" ]; then
    bad "VALUE ORACLE: correct value gave ${n_hit} rows, wrong value gave ${n_miss}"
    note 'the row count discloses whether a post carries this meta value, to a'
    note 'visitor who cannot read the meta. Security invariant 1 in CONTEXT.md.'
    note 'the membership test in get_meta_filters() is not rejecting undeclared keys.'
else
    bad "undeclared key changed the result set (${n_hit} rows for both values, expected 4)"
fi

# ---------------------------------------------------------------------------
# 10. Pagination key vs filter change (blueprint v4).
#
# GB pages a Query through `query-{uniqueId}-page`. A filter change must not
# carry that key forward: page 3 does not exist once a search narrows 4 posts
# (1 per page) to a single row, and WordPress renders an empty loop for it.
#
# The AJAX request itself is built in JS and is not reachable here; this section
# pins the two things HTTP can see — that the fixture reproduces the stale-page
# state, and that the server-rendered Reset href drops the key. The JS half
# (filter change, and the narrowed Reset href) is the manual browser checklist in
# docs/design-history/ajax-page-reset.md.
# ---------------------------------------------------------------------------
echo ""
echo "10. pagination key (page: /${PAGING_PAGE}/)"

PG_KEY='query-gbqfpag0-page'
PG_SEARCH='gbqf%5Bgbqf-loop-paging%5D%5Bsearch%5D=Bravo'

PG_BASE=$(fetch '' "${PAGING_PAGE}" || true)
[ -n "${PG_BASE}" ] || err "empty response for /${PAGING_PAGE}/ — reseed the blueprint (v4+)."
expect "${PG_BASE}" "${M_PAGING}" 1 'paging loop renders 1 of 4 rows per page'

PG_P3=$(fetch "${PG_KEY}=3" "${PAGING_PAGE}" || true)
expect "${PG_P3}" "${M_PAGING}" 1 'page 3 exists unfiltered (fixture has 4 pages)'

# Precondition, not a plugin assertion: this is the state the bug lands in.
PG_STALE=$(fetch "${PG_KEY}=3&${PG_SEARCH}" "${PAGING_PAGE}" || true)
expect "${PG_STALE}" "${M_PAGING}" 0 'precondition: a stale page 3 plus a 1-row search renders an empty loop'

# reset_href <body>  — the first filter block's Reset href, entity-decoded.
reset_href(){
    printf '%s' "${1}" | grep -o 'gbqf-filter-reset[^>]*href="[^"]*"' | head -1 \
        | sed 's/.*href="//; s/"$//; s/&#038;/\&/g; s/&amp;/\&/g' || true
}

PG_RESET=$(reset_href "${PG_STALE}")
if [ -z "${PG_RESET}" ]; then
    bad 'no Reset href on the paging page'
elif printf '%s' "${PG_RESET}" | grep -q 'query-.*-page'; then
    bad "scoped Reset href keeps the pagination key: ${PG_RESET}"
else
    ok 'scoped Reset href drops the pagination key'
fi

# Flat branch of get_reset_url(): the unscoped block on the targeting page.
FLAT_RESET=$(reset_href "$(fetch "${PG_KEY}=3&gbqf_search=Bravo" || true)")
if [ -z "${FLAT_RESET}" ]; then
    bad 'no Reset href on the targeting page'
elif printf '%s' "${FLAT_RESET}" | grep -q 'query-.*-page'; then
    bad "flat Reset href keeps the pagination key: ${FLAT_RESET}"
else
    ok 'flat Reset href drops the pagination key'
fi

echo ""
if [ "${FAIL}" -gt 0 ]; then
    echo -e "\033[31m[X]\033[0m ${FAIL} failed, ${PASS} passed"
    exit 1
fi
echo -e "\033[32m[OK]\033[0m ${PASS} passed"
