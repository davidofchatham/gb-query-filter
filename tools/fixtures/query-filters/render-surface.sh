#!/usr/bin/env bash
#
# query-filters — render-level test harness for the TARGETING rule.
#
# This is the only place the rule is observable at all. wp-cli is structurally
# blind to it, and not by a little:
#
#   * `Targeting::register()` is called from the filter block's
#     render_callback. No render, no registered targets, so
#     `Targeting::match()` sees an empty registry and declines every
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
# Section 2 is CHARACTERIZATION: it pins what the flat params do today and
# accepts either outcome. Section 4 is the one to read first: a loop that no
# filter block claims must never be filtered, which is security invariant 2 in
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
#
# The env's bin/fetch.sh busts the page cache and fails on no response or a
# truncated 200. The -n check stays: a non-200 with no body still exits 0 there.
# err only leaves the $(...) subshell; set -e on the assignment stops the run,
# so always assign the result, never nest the call inside another command.
fetch(){
    local url="${MAIN}/${2:-${PAGE}}/" body
    [ -z "${1:-}" ] || url="${url}?${1}"
    body=$(bash ./bin/fetch.sh "${url}") || err "fetch failed: ${url}"
    [ -n "${body}" ] || err "empty response: ${url}"
    printf '%s' "${body}"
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

BASE=$(fetch)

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

SCOPED=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bsearch%5D=Bravo')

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

FLAT=$(fetch 'gbqf_search=Bravo')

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

FORGED=$(fetch 'gbqf%5Bgbqf-loop-control%5D%5Bsearch%5D=Bravo')

expect "${FORGED}" "${M_CONTROL}"    4 'control loop ignores params forged in its own name'
expect "${FORGED}" "${M_UNSCOPED}"   4 'unscoped loop ignores forged params'
expect "${FORGED}" "${M_SCOPED}"     4 'scoped loop ignores forged params'
expect "${FORGED}" "${M_LEGACY}"     4 'legacy loop ignores forged params'
expect "${FORGED}" "${M_CLASSMATCH}" 4 'classmatch loop ignores forged params'

# ---------------------------------------------------------------------------
# 4. Legacy gbqf-target-* class on an UNCLAIMED loop — the one that matters.
#
# `Targeting::match()` claims a loop only by a registered HTML id or a
# registered target name appearing as one of its classes. The legacy
# 'gbqf-target-' prefix claims nothing, and the unscoped block's '' entry must
# not stand in for a loop nobody named. If either did, flat URL params would
# filter a loop that no filter block claims. That is exactly what security
# invariant 2 forbids, so this section is the reason the whole blueprint exists.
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

ALIAS=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bsearch%5D=Bravo')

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
TX=$(fetch '' "${TAX_PAGE}")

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
# Categories only, rendered as a group of native radios with a leading "All".
#
# The block is seeded with deliberately dirty class attributes (leading dots,
# a stray quote and angle brackets); every assertion below is on what survives
# sanitizing. A page with no buttons group fails the first check by name, and a
# group that fell back to a select fails it too, so removing the rendering
# cannot read as a pass.
BTN_PAGE='gbqf-buttons'
BT=$(fetch '' "${BTN_PAGE}")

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
    && ok 'buttons: "All" is a radio with value=""' \
    || bad "buttons: expected exactly 1 \"All\" radio with value=\"\", got ${n}"

# "All" comes first in the group, and is the checked one with nothing selected.
n=$(count_re "${BT}" 'gbqf-filter-buttons"[^>]*><label[^>]*><input[^>]* value="" +checked')
[ "${n}" = "1" ] \
    && ok 'buttons: "All" is first and checked when nothing is selected' \
    || bad "buttons: expected \"All\" first and checked, got ${n}"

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
    && ok 'buttons: the checked option (All) carries the same button class' \
    || bad "buttons: expected the checked \"All\" label to carry \"fx-btn evilx\", got ${n}"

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
TL=$(fetch '' "${TL_PAGE}")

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
SL=$(fetch '' "${SL_PAGE}")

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

MB=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5Bgbqf_color%5D=red')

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
# would read the right namespace but be handed a Target with no ACF field, so
# gbqf_size would be skipped as unowned and the count would come back 4.
#
# gbqf_size splits the posts 2/2 as well, but across a DIFFERENT pair than
# gbqf_color — so 2 rows here cannot be the Meta Box filter having leaked.
# ---------------------------------------------------------------------------
echo ""
echo "8. ACF field filter, class-matched target (v3)"

ACF=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bmeta%5D%5Bgbqf_size%5D=large')

n_acf=$(rows "${ACF}" "${M_CLASSMATCH}")
if [ "${n_acf}" = "2" ]; then
    ok 'class-matched loop filters on its owned ACF field (2 rows)'
elif [ "${n_acf}" = "4" ]; then
    bad 'class-matched loop NOT filtered by its owned ACF field (4 rows)'
    note 'section 5 passing while this fails means the scope travels off the matched'
    note 'target key but the FIELD LISTS do not — look at what builds the Target and'
    note 'at the fields the filter block registers.'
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

OWN_A=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5Bgbqf_size%5D=large')

n_a=$(rows "${OWN_A}" "${M_SCOPED}")
if [ "${n_a}" = "4" ]; then
    ok 'scoped loop ignores gbqf_size — its block owns no ACF field (4 rows)'
else
    bad "scoped loop rendered ${n_a} rows for a field its block never declared — expected 4"
    note 'the ACF field list on the Target is being ignored, or a fallback is'
    note 'processing every key when the list is empty. An empty list must mean'
    note '"owns nothing", never "owns everything".'
fi

OWN_B=$(fetch 'gbqf%5Bgbqf-alias%5D%5Bmeta%5D%5Bgbqf_color%5D=red')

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

ORACLE_HIT=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5B_gbqf_undeclared%5D=zulu')

ORACLE_MISS=$(fetch 'gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5B_gbqf_undeclared%5D=yankee')

n_hit=$(rows "${ORACLE_HIT}" "${M_SCOPED}")
n_miss=$(rows "${ORACLE_MISS}" "${M_SCOPED}")

if [ "${n_hit}" = "4" ] && [ "${n_miss}" = "4" ]; then
    ok 'an undeclared protected meta key is ignored, right or wrong value (4/4 rows)'
elif [ "${n_hit}" != "${n_miss}" ]; then
    bad "VALUE ORACLE: correct value gave ${n_hit} rows, wrong value gave ${n_miss}"
    note 'the row count discloses whether a post carries this meta value, to a'
    note 'visitor who cannot read the meta. Security invariant 1 in CONTEXT.md.'
    note 'Filters asked for a clause from something other than the fields on the Target.'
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

PG_BASE=$(fetch '' "${PAGING_PAGE}")
expect "${PG_BASE}" "${M_PAGING}" 1 'paging loop renders 1 of 4 rows per page'

PG_P3=$(fetch "${PG_KEY}=3" "${PAGING_PAGE}")
expect "${PG_P3}" "${M_PAGING}" 1 'page 3 exists unfiltered (fixture has 4 pages)'

# Precondition, not a plugin assertion: this is the state the bug lands in.
PG_STALE=$(fetch "${PG_KEY}=3&${PG_SEARCH}" "${PAGING_PAGE}")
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
PG_FLAT=$(fetch "${PG_KEY}=3&gbqf_search=Bravo")
FLAT_RESET=$(reset_href "${PG_FLAT}")
if [ -z "${FLAT_RESET}" ]; then
    bad 'no Reset href on the targeting page'
elif printf '%s' "${FLAT_RESET}" | grep -q 'query-.*-page'; then
    bad "flat Reset href keeps the pagination key: ${FLAT_RESET}"
else
    ok 'flat Reset href drops the pagination key'
fi

# ---------------------------------------------------------------------------
# 11. Presets and taxonomy ownership (blueprint v9, page /gbqf-presets/).
#
# Security invariant 1: a URL filter must not override a loop's preset, so it
# may only narrow. Each preset loop is asked for something outside its preset;
# ANDed beside the preset that narrows, merged into the preset's own list or OR
# group it widens. The table in manifest.php `presets` gives both counts, and
# each failure message names which one came back.
#
# Then invariant 3 for taxonomies: a block that owns only `category` must ignore
# a tag in its namespace, by either URL route.
# ---------------------------------------------------------------------------
PRESET_PAGE='gbqf-presets'
M_P_TAG='GBQFX-PRESET-TAG'
M_P_SEARCH='GBQFX-PRESET-SEARCH'
M_P_TAXOR='GBQFX-PRESET-TAXOR'
M_P_METAOR='GBQFX-PRESET-METAOR'
M_OWNED='GBQFX-OWNED-CAT'

echo ""
echo "11. presets and taxonomy ownership (page: /${PRESET_PAGE}/, v9)"

PR_BASE=$(fetch '' "${PRESET_PAGE}")

# Preconditions: each preset narrows its loop as designed. A loop at the wrong
# base count means the preset never reached the query, and every row below would
# measure something else.
for spec in "${M_P_TAG}:2" "${M_P_SEARCH}:1" "${M_P_TAXOR}:2" "${M_P_METAOR}:2" "${M_OWNED}:4"; do
    marker="${spec%%:*}"; want="${spec##*:}"
    n=$(rows "${PR_BASE}" "${marker}")
    [ "${n}" = "${want}" ] || err "presets: ${marker} rendered ${n} rows with no filter, expected ${want} — reseed (v9), and check schema.php is loaded on HTTP requests"
done
ok 'presets: every loop renders its preset base count'

# Term ids are site-specific, so read them off the tag checkboxes the page renders.
tag_id(){
    printf '%s' "${PR_BASE}" | grep -o -E "value=\"[0-9]+\"[^>]*/><span>${1}</span>" | head -1 \
        | sed -E 's/^value="([0-9]+)".*/\1/' || true
}
TAG_ONE=$(tag_id 'GBQF Tag One')
TAG_TWO=$(tag_id 'GBQF Tag Two')
{ [ -n "${TAG_ONE}" ] && [ -n "${TAG_TWO}" ]; } \
    || err "presets: could not read the fixture tag ids off the page (one='${TAG_ONE}', two='${TAG_TWO}')"

# scoped <target-id> <key-path> <value>  — one encoded scoped param.
scoped(){ printf 'gbqf%%5B%s%%5D%s=%s' "${1}" "${2}" "${3}"; }

# narrow <body> <marker> <holds> <widens> <label>
narrow(){
    local got; got=$(rows "${1}" "${2}")
    if [ "${got}" = "${3}" ]; then
        ok "${5} (${got} row(s))"
    elif [ "${got}" = "${4}" ]; then
        bad "${5} — got ${got} row(s): the URL filter WIDENED the preset (security invariant 1)"
    else
        bad "${5} — expected ${3} row(s), got ${got}"
    fi
}

PR=$(fetch "$(scoped gbqf-loop-preset-tag '%5Btag%5D%5B%5D' "${TAG_ONE}")" "${PRESET_PAGE}")
expect "${PR}" "${M_P_TAG}" 2 'presets: a tag inside the tag__in preset keeps its 2 rows (control)'

PR=$(fetch "$(scoped gbqf-loop-preset-tag '%5Btag%5D%5B%5D' "${TAG_TWO}")" "${PRESET_PAGE}")
narrow "${PR}" "${M_P_TAG}" 0 4 'presets: a tag outside the tag__in preset narrows to nothing'

PR=$(fetch "$(scoped gbqf-loop-preset-search '%5Bsearch%5D' 'GBQF')" "${PRESET_PAGE}")
narrow "${PR}" "${M_P_SEARCH}" 1 4 'presets: a search keeps the preset search term'

# Through [tax][post_tag], not [tag]: only the `tax` route builds tax_query
# clauses, and [tag] goes to tag__in, which never meets this preset.
PR=$(fetch "$(scoped gbqf-loop-preset-taxor '%5Btax%5D%5Bpost_tag%5D%5B%5D' "${TAG_TWO}")" "${PRESET_PAGE}")
narrow "${PR}" "${M_P_TAXOR}" 0 4 'presets: a taxonomy term is ANDed beside an OR tax_query preset'

PR=$(fetch "$(scoped gbqf-loop-preset-metaor '%5Bmeta%5D%5Bgbqf_size%5D' 'small')" "${PRESET_PAGE}")
narrow "${PR}" "${M_P_METAOR}" 1 3 'presets: an owned field is ANDed beside an OR meta_query preset'

# Ownership. The control is the tag-one row above: the same id through the same
# route filters a block that owns post_tag, so 4 here is the rule, not a dead param.
PR=$(fetch "$(scoped gbqf-loop-owned-cat '%5Btag%5D%5B%5D' "${TAG_ONE}")" "${PRESET_PAGE}")
expect "${PR}" "${M_OWNED}" 4 'ownership: a block owning only category ignores [tag]'

PR=$(fetch "$(scoped gbqf-loop-owned-cat '%5Btax%5D%5Bpost_tag%5D%5B%5D' "${TAG_ONE}")" "${PRESET_PAGE}")
expect "${PR}" "${M_OWNED}" 4 'ownership: a block owning only category ignores [tax][post_tag]'

# And the loop is claimed: an unowned-taxonomy 4 must not be "not ours at all".
PR=$(fetch "$(scoped gbqf-loop-owned-cat '%5Bsearch%5D' 'Bravo')" "${PRESET_PAGE}")
expect "${PR}" "${M_OWNED}" 1 'ownership: the same block still filters its loop (search control)'

# ---------------------------------------------------------------------------
# 12. ACF checkbox values within one field are ORed (blueprint v10, issue #12).
#
# A taxonomy checkbox set shows posts in ANY ticked term. An ACF checkbox field
# used to emit one LIKE clause per ticked value and AND them all, so ticking two
# values asked for posts carrying BOTH, which is usually none. Values within a
# field are now ORed; different fields stay ANDed.
#
# The table in manifest.php (posts) gives each request's OR and AND counts, and
# every failure message says which one came back. The last request also pins the
# other half: ORing the field's values must not OR the field with gbqf_size.
# ---------------------------------------------------------------------------
AM_PAGE='gbqf-acfmulti'
AM_TARGET='gbqf-loop-acfmulti'
M_ACFMULTI='GBQFX-ACFMULTI'

echo ""
echo "12. ACF checkbox values are ORed within a field (page: /${AM_PAGE}/, v10)"

AM_BASE=$(fetch '' "${AM_PAGE}")
n=$(rows "${AM_BASE}" "${M_ACFMULTI}")
[ "${n}" = "4" ] || err "acfmulti: loop rendered ${n} rows with no filter, expected 4 — reseed (v10), and check schema.php is loaded on HTTP requests"

# finish_q <value>...  — the query string ticking those values on gbqf_finish.
finish_q(){
    local q='' v
    for v in "${@}"; do
        q="${q:+${q}&}$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_finish%5D%5B%5D' "${v}")"
    done
    printf '%s' "${q}"
}

# or_rows <body> <or-count> <and-count> <label>
or_rows(){
    local got; got=$(rows "${1}" "${M_ACFMULTI}")
    if [ "${got}" = "${2}" ]; then
        ok "${4} (${got} row(s))"
    elif [ "${got}" = "${3}" ]; then
        bad "${4} — got ${got} row(s): the ticked values were ANDed, not ORed (issue #12)"
    else
        bad "${4} — expected ${2} row(s), got ${got}"
    fi
}

AM=$(fetch "$(finish_q matte)" "${AM_PAGE}")
or_rows "${AM}" 2 2 'acf checkboxes: one ticked value filters to its posts (control)'

AM=$(fetch "$(finish_q matte gloss)" "${AM_PAGE}")
or_rows "${AM}" 3 0 'acf checkboxes: two ticked values show posts with either'

AM=$(fetch "$(finish_q matte satin)" "${AM_PAGE}")
or_rows "${AM}" 3 1 'acf checkboxes: a post carrying both ticked values shows once'

AM=$(fetch "$(finish_q matte gloss)&$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_size%5D' 'large')" "${AM_PAGE}")
or_rows "${AM}" 2 0 'acf checkboxes: ORed values are still ANDed with another field'

# The control: a named group of three checkboxes, one per choice.
n=$(count_re "${AM_BASE}" 'role="group" aria-labelledby="gbqf[0-9]+_acf_gbqf_finish_label"')
[ "${n}" = "1" ] \
    && ok 'acf checkboxes: the set is a named group (role=group + aria-labelledby)' \
    || bad "acf checkboxes: expected exactly 1 named group for gbqf_finish, got ${n} — is the control rendered (blueprint v10 seeded)?"

n=$(count_re "${AM_BASE}" '<input type="checkbox" name="[^"]*" value="(matte|gloss|satin|0)"')
[ "${n}" = "4" ] \
    && ok 'acf checkboxes: one checkbox per choice (4, one of them "0")' \
    || bad "acf checkboxes: expected 4 checkboxes, got ${n}"

check_refs "${AM_BASE}" 'acf checkboxes page'

# ---------------------------------------------------------------------------
# 13. One application per render (issue #14).
#
# GenerateBlocks 2.x fires `generateblocks_query_loop_args` and then
# `generateblocks_query_wp_query_args` for one Query block, and GBQF hooks both.
# A search merged twice adds its term twice, and no row count shows it, so
# schema.php prints the final `s` of the preset-search loop (preset 'Alpha') as an
# HTML comment. Once is "Alpha GBQF"; twice is "Alpha GBQF GBQF".
# ---------------------------------------------------------------------------
echo ""
echo "13. one application per render (page: /${PRESET_PAGE}/, issue #14)"

PB=$(fetch "$(scoped gbqf-loop-preset-search '%5Bsearch%5D' 'GBQF')" "${PRESET_PAGE}")

# Precondition: the probe printed, or every check below passes on nothing.
n=$(count_re "${PB}" 'GBQFX-PROBE-S::')
[ "${n}" = "1" ] \
    && ok 'probe: the preset-search loop reported its final query once' \
    || bad "probe: expected 1 GBQFX-PROBE-S comment, got ${n} — is schema.php loaded on HTTP requests, and does the theme call wp_footer()?"

got=$(printf '%s' "${PB}" | grep -o 'GBQFX-PROBE-S::[^:]*::END' | sed -E 's/^GBQFX-PROBE-S:://; s/::END$//' | head -1 || true)
[ "${got}" = 'Alpha GBQF' ] \
    && ok 'search: the visitor term is merged into the preset once ("Alpha GBQF")' \
    || bad "search: expected \"Alpha GBQF\", got \"${got}\" — the filters ran more than once for one render (issue #14)"

# ---------------------------------------------------------------------------
# 14. A Query block that inherits the template's query (blueprint v11).
#
# With "inherit query from template" on, GenerateBlocks 2.x loops over the main
# $wp_query and never builds args, so `generateblocks_query_wp_query_args` does
# not fire and the filters had nothing to act on. The claimed loop must filter,
# and its page numbers (which GenerateBlocks reads from the global $wp_query)
# must follow the filtered set. A loop no filter block claims must stay whole
# (security invariant 2), and the query swapped in for the claimed loop must not
# leak into the loop after it.
#
# The archive shows 3 of the 4 posts a page (schema.php), so no filter is 3 rows
# on 2 pages; search=Bravo is 1 row on 1 page; gbqf_color=red is 2 rows on 1 page.
# The theme's own pagination is in every response, so page numbers are compared
# between requests, not counted against a number.
# ---------------------------------------------------------------------------
AR_URL='category/gbqf-fixture'
AR_TARGET='gbqf-loop-inherit'
AR_CONTROL='gbqf-loop-inherit-control'
M_INHERIT='GBQFX-INHERIT'
M_INHERIT_CTL='GBQFX-INHERIT-CTL'

echo ""
echo "14. an inherited-query Query block (page: /${AR_URL}/, v11)"

AR_BASE=$(fetch '' "${AR_URL}")
n=$(rows "${AR_BASE}" "${M_INHERIT}")
m=$(rows "${AR_BASE}" "${M_INHERIT_CTL}")
{ [ "${n}" = "3" ] && [ "${m}" = "3" ]; } \
    || err "archive: claimed ${n} / control ${m} rows with no filter, expected 3 / 3 — reseed (v11), and check schema.php is loaded on HTTP requests and the theme calls wp_footer()"
AR_PN=$(count_re "${AR_BASE}" 'page-numbers')

# page_state <body> <loop id> <swapped 0|1> <label>
# The conditional tags inside the block must describe the archive, not the
# filtered query: schema.php prints them per loop, with whether the global query
# was swapped. The category's id is read from the unfiltered archive.
AR_QO=$(printf '%s' "${AR_BASE}" | grep -o "GBQFX-PROBE-P::${AR_CONTROL}::[^:]*::END" | sed -E 's/.* qo=([0-9]+)::END$/\1/' | head -1 || true)
case "${AR_QO}" in
    ''|*[!0-9]*|0) err "archive: no page-state probe for the control loop (got '${AR_QO}') — is schema.php loaded, and does the theme call wp_footer()?" ;;
esac
page_state(){
    local got; got=$(printf '%s' "${1}" | grep -o "GBQFX-PROBE-P::${2}::[^:]*::END" | sed -E "s/^GBQFX-PROBE-P::${2}:://; s/::END\$//" | head -1 || true)
    if [ "${got}" = "swapped=${3} search=0 category=1 qo=${AR_QO}" ]; then
        ok "${4} (${got})"
    else
        bad "${4} — expected 'swapped=${3} search=0 category=1 qo=${AR_QO}', got '${got}'"
    fi
}
page_state "${AR_BASE}" "${AR_TARGET}" 0 'inherit: an unfiltered claimed loop sees the main query'
page_state "${AR_BASE}" "${AR_CONTROL}" 0 'inherit: an unfiltered control loop sees the main query'


AR=$(fetch "$(scoped "${AR_TARGET}" '%5Bsearch%5D' 'Bravo')" "${AR_URL}")
expect "${AR}" "${M_INHERIT}" 1 'inherit: a search narrows the claimed loop to its match'
expect "${AR}" "${M_INHERIT_CTL}" 3 'inherit: the control after it is not filtered (the swapped query is restored)'
n=$(count_re "${AR}" 'page-numbers')
[ "${n}" -lt "${AR_PN}" ] \
    && ok "inherit: the page numbers follow the filtered set (${AR_PN} -> ${n} page-numbers)" \
    || bad "inherit: page numbers unchanged after the search (${AR_PN} -> ${n}) — they still describe the unfiltered archive"
page_state "${AR}" "${AR_TARGET}" 1 'inherit: with a search the swapped query still reports a category archive, not a search'
page_state "${AR}" "${AR_CONTROL}" 0 'inherit: the control loop after it sees the main query again'

AR=$(fetch "$(scoped "${AR_TARGET}" '%5Bmeta%5D%5Bgbqf_color%5D' 'red')" "${AR_URL}")
expect "${AR}" "${M_INHERIT}" 2 'inherit: an owned custom field narrows the claimed loop'
page_state "${AR}" "${AR_TARGET}" 1 'inherit: with a color filter the swapped query still reports a category archive, not a search'
page_state "${AR}" "${AR_CONTROL}" 0 'inherit: the control loop after a color filter sees the main query again'

# Invariant 2: nothing claims the control, by its own namespace or the flat one.
AR=$(fetch "$(scoped "${AR_CONTROL}" '%5Bsearch%5D' 'Bravo')&gbqf_search=Bravo" "${AR_URL}")
expect "${AR}" "${M_INHERIT_CTL}" 3 'inherit: a loop no filter block claims is never filtered'
expect "${AR}" "${M_INHERIT}" 3 'inherit: params for another namespace leave the claimed loop whole'

# ---------------------------------------------------------------------------
# 15. A filter change on a paged archive lands on page 1 (blueprint v11).
#
# An archive pages through its path (/category/x/page/2/) or `paged`, not through
# a `query-{id}-page` key. A filter form that submits to the current path, or a
# Reset link that keeps it, sends the visitor to page 2 of a set that may not have
# one. HTTP can see the two server-rendered halves: the form's `action` and the
# Reset href. The AJAX request is built in JS and is a manual browser check.
# ---------------------------------------------------------------------------
echo ""
echo "15. paged archive (page: /${AR_URL}/page/2/, v11)"

AR_P2=$(fetch '' "${AR_URL}/page/2")
expect "${AR_P2}" "${M_INHERIT}" 1 'paged: page 2 of the archive renders its 1 remaining row (claimed loop)'
expect "${AR_P2}" "${M_INHERIT_CTL}" 1 'paged: page 2 of the archive renders its 1 remaining row (control loop)'

n=$(count_re "${AR_P2}" 'class="gbqf-filter-form" method="get" action="[^"]*/category/gbqf-fixture/"')
[ "${n}" = "1" ] \
    && ok 'paged: the form on page 2 submits to the unpaged archive' \
    || bad "paged: expected the form's action to be the unpaged archive path, found ${n} — a filter change on page 2 stays on page 2"

AR_P2F=$(fetch "$(scoped "${AR_TARGET}" '%5Bsearch%5D' 'Bravo')" "${AR_URL}/page/2")
AR_RESET=$(reset_href "${AR_P2F}")
if [ -z "${AR_RESET}" ]; then
    bad 'paged: no Reset href on the archive'
elif printf '%s' "${AR_RESET}" | grep -q '/page/[0-9]'; then
    bad "paged: Reset keeps the page in the path: ${AR_RESET}"
else
    ok 'paged: Reset drops the page from the path'
fi

# ---------------------------------------------------------------------------
# 16. Several values on one custom field (blueprint v12, issue #16).
#
# Meta Box: Filters::get_meta_filters() read an array value with reset(), so of
# several ticked values only the first filtered. They are now ORed, as the ACF
# values in section 12 are. No Meta Box control emits an array, so the request is
# built by hand.
#
# ACF: the array branch dropped falsy values, and "0" is falsy, so a ticked "0"
# read as ticking nothing and the field stopped filtering.
#
# Counts come from the tables in manifest.php (posts, v12). A failure says which
# wrong answer came back.
# ---------------------------------------------------------------------------
echo ""
echo "16. several values on one custom field (page: /${AM_PAGE}/, v12)"

# multi_q <field> <value>...  — the query string ticking those values on a field.
multi_q(){
    local f="${1}" q='' v
    shift
    for v in "${@}"; do
        q="${q:+${q}&}$(scoped "${AM_TARGET}" "%5Bmeta%5D%5B${f}%5D%5B%5D" "${v}")"
    done
    printf '%s' "${q}"
}

# multi_rows <body> <expected> <wrong> <wrong-meaning> <label>
multi_rows(){
    local got; got=$(rows "${1}" "${M_ACFMULTI}")
    if [ "${got}" = "${2}" ]; then
        ok "${5} (${got} row(s))"
    elif [ "${got}" = "${3}" ]; then
        bad "${5} — got ${got} row(s): ${4} (issue #16)"
    else
        bad "${5} — expected ${2} row(s), got ${got}"
    fi
}

TONE='the Meta Box checkbox list'
FIRST='only the first ticked value filtered'
AM=$(fetch "$(multi_q gbqf_tone warm)" "${AM_PAGE}")
multi_rows "${AM}" 2 2 "${FIRST}" "${TONE}: one ticked value filters to its posts (control)"

AM=$(fetch "$(multi_q gbqf_tone warm cool)" "${AM_PAGE}")
multi_rows "${AM}" 3 2 "${FIRST}" "${TONE}: two ticked values show posts with either"

AM=$(fetch "$(multi_q gbqf_tone cool warm)" "${AM_PAGE}")
multi_rows "${AM}" 3 1 "${FIRST}" "${TONE}: the order of the ticked values does not matter"

AM=$(fetch "$(multi_q gbqf_tone warm neutral)" "${AM_PAGE}")
multi_rows "${AM}" 3 2 "${FIRST}" "${TONE}: a post carrying both ticked values shows once"

AM=$(fetch "$(multi_q gbqf_tone warm cool)&$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_size%5D' 'large')" "${AM_PAGE}")
multi_rows "${AM}" 2 1 "${FIRST}" "${TONE}: ORed values are still ANDed with another field"

ZERO='the ticked "0" was dropped, so the field stopped filtering'
AM=$(fetch "$(multi_q gbqf_finish 0)" "${AM_PAGE}")
multi_rows "${AM}" 1 4 "${ZERO}" 'acf checkboxes: a ticked "0" filters to its post'

AM=$(fetch "$(multi_q gbqf_finish matte 0)" "${AM_PAGE}")
multi_rows "${AM}" 3 2 "${ZERO}" 'acf checkboxes: a ticked "0" is ORed with another ticked value'

# ---------------------------------------------------------------------------
# 17. The status sentence and live region for the AJAX swap (issue #4).
#
# The AJAX script reads `data-gbqf-status` from the loop it fetches and writes it
# to the filter block's `role="status"` region. HTTP can see both halves: the
# sentence on a claimed loop (and its absence on an unclaimed one, which would
# publish a result count the visitor has no filter for, security invariant 2),
# and the empty region in the DOM from page load. Writing the region and moving
# focus are JS, a manual browser check.
#
# The paging page shows 1 of 4 rows per page, so "of N" is exercised; the search
# narrows it to one row, where the total equals what is shown.
# ---------------------------------------------------------------------------
echo ""
echo "17. status sentence and live region (pages: /${PAGE}/, /${PAGING_PAGE}/)"

# status_of <body> <loop id>  — the loop root's data-gbqf-status, or nothing.
status_of(){
    printf '%s' "${1}" | grep -o "<[a-z]*[^>]* id=\"${2}\"[^>]*>" | head -1 \
        | grep -o 'data-gbqf-status="[^"]*"' | sed 's/^[^"]*"//; s/"$//' || true
}

# expect_status <body> <loop id> <sentence> <label>
expect_status(){
    local got; got=$(status_of "${1}" "${2}")
    if [ "${got}" = "${3}" ]; then
        ok "${4} (\"${got}\")"
    else
        bad "${4} — expected \"${3}\", got \"${got}\""
    fi
}

expect_status "${BASE}" 'gbqf-loop-scoped' 'Showing 4 results' 'a claimed loop carries the count of what it shows'
expect_status "${SCOPED}" 'gbqf-loop-scoped' 'Showing 1 result' 'a filtered claimed loop carries the singular count'

got=$(status_of "${BASE}" 'gbqf-loop-control')
[ -z "${got}" ] \
    && ok 'an unclaimed loop publishes no count' \
    || bad "an unclaimed loop carries a status (\"${got}\"): its result count is public with no filter block for it (security invariant 2)"

got=$(status_of "${BASE}" 'gbqf-loop-legacy')
[ -z "${got}" ] \
    && ok 'a loop claimed by nothing but a gbqf-target-* class publishes no count' \
    || bad "the orphan-class loop carries a status (\"${got}\")"

expect_status "${PG_BASE}" 'gbqf-loop-paging' 'Showing 1 of 4 results' 'a paged loop says how many of the total it shows'

PG_FILTERED=$(fetch "${PG_SEARCH}" "${PAGING_PAGE}")
expect_status "${PG_FILTERED}" 'gbqf-loop-paging' 'Showing 1 result' 'the total equals what is shown once the search narrows it'

PG_NONE=$(fetch 'gbqf%5Bgbqf-loop-paging%5D%5Bsearch%5D=Nonexistentterm' "${PAGING_PAGE}")
expect_status "${PG_NONE}" 'gbqf-loop-paging' 'No results found' 'an empty result set says so'

n=$(count_re "${PG_BASE}" 'class="gbqf-status screen-reader-text" role="status" data-gbqf-fallback="Results updated"></div>')
[ "${n}" = "1" ] \
    && ok 'an AJAX filter block renders its empty status region, with the fallback text' \
    || bad "expected one empty status region on the AJAX page, found ${n}"

n=$(count_re "${BASE}" 'role="status"')
[ "${n}" = "0" ] \
    && ok 'a filter block with AJAX off renders no status region' \
    || bad "expected no status region where AJAX is off, found ${n}"

# ---------------------------------------------------------------------------
# 18. A target id with capitals and a dot (issue #13, blueprint v13).
#
# PHP reduces the id with sanitize_key() for its registry and URL namespace
# ('gbqf-casetarget'), but HTML ids and classes are case-sensitive, so the
# script must look the loop up by the id the author wrote. The block therefore
# carries both: `data-gbqf-target-id` (the DOM lookup, the raw value) and
# `data-gbqf-scope-id` (the URL scope, the key). Reading them is all HTTP can do;
# the lookup itself is a browser check. The field names pin the other half: the
# namespace must stay the key, or PHP reads nothing the form wrote.
# ---------------------------------------------------------------------------
CT_PAGE='gbqf-casetarget'
CT=$(fetch '' "${CT_PAGE}")

echo ""
echo "18. mixed-case target id (page: /${CT_PAGE}/)"

n=$(count_re "${CT}" 'data-gbqf-target-id="Gbqf-Case\.Target"')
[ "${n}" = 1 ] \
    && ok 'the DOM lookup attribute carries the target id as the author wrote it' \
    || bad "expected data-gbqf-target-id=\"Gbqf-Case.Target\" once, got ${n}"

n=$(count_re "${CT}" 'data-gbqf-scope-id="gbqf-casetarget"')
[ "${n}" = 1 ] \
    && ok 'the URL scope attribute carries the sanitized key' \
    || bad "expected data-gbqf-scope-id=\"gbqf-casetarget\" once, got ${n}"

n=$(count_re "${CT}" 'name="gbqf\[gbqf-casetarget\]\[search\]"')
[ "${n}" = 1 ] \
    && ok 'the form still writes the sanitized key as its URL namespace' \
    || bad "expected the search field named gbqf[gbqf-casetarget][search] once, got ${n}"

# ---------------------------------------------------------------------------
# 19. The optional Search button (FW-11, blueprint v15).
#
# Six search blocks on one page (manifest.php `searchbutton`), counted across the
# page: four carry a button, and the block with the toggle unset and the block
# with search off carry none. Clicking it is the form's own submit, a manual
# browser check.
# ---------------------------------------------------------------------------
SB_PAGE='gbqf-searchbutton'
SB=$(fetch '' "${SB_PAGE}")

echo ""
echo "19. search button (page: /${SB_PAGE}/)"

# sb_count <ERE> <n> <label>
sb_count(){
    local got; got=$(count_re "${SB}" "${1}")
    if [ "${got}" = "${2}" ]; then
        ok "search button: ${3} (${got})"
    else
        bad "search button: ${3} - expected ${2}, got ${got}"
    fi
}

sb_count 'id="gbqf[0-9]+_search_input"' 5 'precondition: five search inputs rendered'
sb_count '_search_input"[^>]*/><button type="submit"' 4 'a submit button follows the input, only where turned on'
sb_count '<svg class="gbqf-search-icon"[^>]*aria-hidden="true" focusable="false"' 3 'every icon is hidden from assistive tech and not focusable'
sb_count '</svg><span class="screen-reader-text">Search</span></button>' 2 'icon only (default, and an unknown value) is named "Search"'
sb_count '<button type="submit">Search</button>' 1 'text only shows the word and no icon'
sb_count '<button type="submit" class="fx-search evilx"><svg class="gbqf-search-icon"[^>]*>(<[^>]*>)*</svg> Search</button>' 1 'icon and text: icon first, with the sanitized class'

check_refs "${SB}" 'search-button page'

# ---------------------------------------------------------------------------
# 20. Apply on selection only where AJAX can run (issue #18, blueprint v16).
#
# A block with AJAX off, or with no target ID, renders the Apply button whatever
# its saved setting. The reason is in ADR-0003.
# ---------------------------------------------------------------------------
AM_PAGE='gbqf-applymode'
AM=$(fetch '' "${AM_PAGE}")

echo ""
echo "20. apply mode (page: /${AM_PAGE}/)"

# am_count <ERE> <n> <label>
am_count(){
    local got; got=$(count_re "${AM}" "${1}")
    if [ "${got}" = "${2}" ]; then
        ok "apply mode: ${3} (${got})"
    else
        bad "apply mode: ${3} - expected ${2}, got ${got}"
    fi
}

am_count '<div class="gbqf-query-filter-block"' 4 'precondition: four filter blocks rendered'
am_count 'data-gbqf-target-id="gbqf-am-off"[^>]*data-gbqf-auto-apply="0"' 1 'AJAX off does not apply on selection'
am_count '<button type="submit" class="fx-am-off">Apply</button>' 1 'AJAX off renders Apply'
am_count '<div class="gbqf-query-filter-block" data-gbqf-auto-apply="0"' 1 'no target ID does not apply on selection'
am_count '<button type="submit" class="fx-am-nolink">Apply</button>' 1 'no target ID renders Apply'
am_count 'data-gbqf-target-id="gbqf-am-ajax"[^>]*data-gbqf-auto-apply="1"' 1 'AJAX with a target still applies on selection'
am_count 'fx-am-ajax' 0 'AJAX with a target renders no Apply'
am_count 'data-gbqf-target-id="gbqf-am-apply"[^>]*data-gbqf-auto-apply="0"' 1 'a saved Apply button still waits for the click'
am_count '<button type="submit" class="fx-am-apply">Apply</button>' 1 'a saved Apply button renders once'

# ---------------------------------------------------------------------------
# 21. An ACF value matches however the field stores it (page /gbqf-acfmulti/).
#
# A field that takes several values (a checkbox, or a select with "multiple")
# stores a serialized list; any other stores the value itself. The control, and
# so the shape of the request, does not follow from that: a list field can send
# one value, and a single-value field can send an array. Both must still match.
# ---------------------------------------------------------------------------
echo ""
echo "21. ACF value shape and storage (page: /gbqf-acfmulti/)"

AM_PAGE='gbqf-acfmulti'

AM=$(fetch "$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_finish%5D' 'matte')" "${AM_PAGE}")
expect "${AM}" "${M_ACFMULTI}" 2 'one value filters a field that stores a list'

AM=$(fetch "$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_finish%5D' '0')" "${AM_PAGE}")
expect "${AM}" "${M_ACFMULTI}" 1 'a single "0" filters a field that stores a list'

AM=$(fetch "$(scoped "${AM_TARGET}" '%5Bmeta%5D%5Bgbqf_size%5D%5B%5D' 'large')" "${AM_PAGE}")
expect "${AM}" "${M_ACFMULTI}" 2 'an array value filters a single-value field'

# ---------------------------------------------------------------------------
# 22. Result counts on taxonomy options (FW-10, blueprint v17).
#
# The counts travel on the loop's root element. A number is the posts matching
# the loop's own query and every other active filter, plus that option, ignoring
# the option's own field. A term with no posts is left out (the script reads it
# as 0). The table of posts is in manifest.php `counts`.
# ---------------------------------------------------------------------------
CNT_PAGE='gbqf-counts'
CNT_MAIN='gbqf-loop-cnt-main'
CNT_TERMS=$(bash ./bin/wp.sh "${SITE}" term list category post_tag gbqf_topic --fields=term_id,slug --format=csv </dev/null | tr -d '\r') \
    || err "could not list the terms for section 22"

echo ""
echo "22. result counts (page: /${CNT_PAGE}/)"

# term_id <slug>
term_id(){ printf '%s\n' "${CNT_TERMS}" | awk -F, -v slug="${1}" '$2 == slug { print $1 }'; }

# counts <body> <loop id>  - "none", or "tax[slug=n,...] ..." sorted.
counts(){
    printf '%s' "${1}" | TERMS="${CNT_TERMS}" python3 -c '
import html, json, os, re, sys
tag = re.search(r"<div\b[^>]*\sid=\"%s\"[^>]*>" % sys.argv[1], sys.stdin.read())
if not tag:
    print("no loop")
    sys.exit()
attr = re.search(r"data-gbqf-counts=\"([^\"]*)\"", tag.group(0))
if not attr:
    print("none")
    sys.exit()
names = dict(line.split(",", 1) for line in os.environ["TERMS"].splitlines()[1:])
data = json.loads(html.unescape(attr.group(1)))
print(" ".join("%s[%s]" % (tax, ",".join(sorted("%s=%d" % (names[i], n) for i, n in dict(terms).items()))) for tax, terms in sorted(data.items())))
' "${2}"
}

# cnt <body> <loop id> <expected> <label>
cnt(){
    local got; got=$(counts "${1}" "${2}")
    if [ "${got}" = "${3}" ]; then
        ok "counts: ${4}"
    else
        bad "counts: ${4} - expected '${3}', got '${got}'"
    fi
}

# cnt_q <suffix> <value>  - a scoped param of the main loop.
cnt_q(){ scoped "${CNT_MAIN}" "${1}" "${2}"; }

DOGS=$(term_id cnt-dogs)
BLUE=$(term_id cnt-blue)
[ -n "${DOGS}" ] && [ -n "${BLUE}" ] || err "counts terms missing - reseed (run.sh --seed)"

ALL='category[cnt-animals=5,cnt-dogs=3] gbqf_topic[cnt-north=5,cnt-town=3] post_tag[cnt-blue=3,cnt-red=2]'

CNT=$(fetch '' "${CNT_PAGE}")
expect "${CNT}" GBQFX-CNT-MAIN 2 'counts precondition: the main loop pages at 2'
cnt "${CNT}" "${CNT_MAIN}" "${ALL}" 'no filters; a parent term counts its children, category and custom taxonomy alike'
cnt "${CNT}" gbqf-loop-cnt-preset 'category[cnt-animals=3,cnt-dogs=2]' "the loop's own preset applies; unowned taxonomies are left out"
cnt "${CNT}" gbqf-loop-cnt-late 'category[cnt-animals=4,cnt-dogs=2] gbqf_topic[cnt-north=4,cnt-town=2] post_tag[cnt-blue=2,cnt-red=2]' 'a constraint hooked after ours applies'
cnt "${CNT}" gbqf-loop-cnt-offset 'none' 'an offset loop has no counts'
cnt "${CNT}" gbqf-loop-cnt-off 'none' 'a block with the setting off writes nothing'
cnt "${CNT}" gbqf-loop-cnt-none 'none' 'an unclaimed loop has no counts'

n=$(count_re "${CNT}" 'data-gbqf-taxonomy="[^"]*"')
[ "${n}" = "21" ] && ok 'counts: only blocks with a setting on mark their taxonomy fields' \
    || bad "counts: expected 21 marked taxonomy fields, got ${n}"

n=$(count_re "${CNT}" 'data-gbqf-options-updated="Filter options updated"')
[ "${n}" = "5" ] && ok 'counts: each Apply form with a setting on can announce a refresh, AJAX on or off' \
    || bad "counts: expected the refresh message on 5 status regions, got ${n}"

CNT=$(fetch "$(cnt_q '%5Bcat%5D%5B%5D' "${DOGS}")" "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" 'category[cnt-animals=5,cnt-dogs=3] gbqf_topic[cnt-north=3,cnt-town=3] post_tag[cnt-blue=2,cnt-red=1]' 'a selection is ignored by its own field and applies to the others'

CNT=$(fetch "$(cnt_q '%5Bcat%5D%5B%5D' "${DOGS}")&$(cnt_q '%5Btag%5D%5B%5D' "${BLUE}")" "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" 'category[cnt-animals=3,cnt-dogs=2] gbqf_topic[cnt-north=2,cnt-town=2] post_tag[cnt-blue=2,cnt-red=1]' 'two fields together'

CNT=$(fetch "$(cnt_q '%5Bsearch%5D' 'Lima')" "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" 'category[cnt-animals=3,cnt-dogs=2] gbqf_topic[cnt-north=3,cnt-town=2] post_tag[cnt-blue=2,cnt-red=1]' 'search applies'

CNT=$(fetch "$(cnt_q '%5Bsearch%5D' 'Lima')&$(cnt_q '%5Btax%5D%5Bgbqf_topic%5D%5B%5D' "$(term_id cnt-town)")" "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" 'category[cnt-animals=2,cnt-dogs=2] gbqf_topic[cnt-north=3,cnt-town=2] post_tag[cnt-blue=1,cnt-red=1]' 'search and a taxonomy'

CNT=$(fetch "$(cnt_q '%5Bmeta%5D%5Bgbqf_color%5D' 'red')" "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" 'category[cnt-animals=3,cnt-dogs=2] gbqf_topic[cnt-north=3,cnt-town=2] post_tag[cnt-blue=1,cnt-red=2]' 'a custom field applies'

CNT=$(fetch 'query-gbqfcnm0-page=2' "${CNT_PAGE}")
cnt "${CNT}" "${CNT_MAIN}" "${ALL}" 'a later page counts every matching post'

# The count is a promise: the parent category returns its child's posts too
# (FW-17). Its direct posts alone give 1.
CNT=$(fetch "$(scoped gbqf-loop-cnt-preset '%5Bcat%5D%5B%5D' "$(term_id cnt-animals)")" "${CNT_PAGE}")
expect "${CNT}" GBQFX-CNT-PRESET 3 'counts: a parent category returns the posts of its child categories'

# Options with no results (FW-10, limitOptions). The loop holds Kilo One (red),
# Lima Four (blue), and Mike Six (no terms): a term emptied by a filter is listed as 0, and one the
# loop never has (Dogs, Town) is left out.
LIM='gbqf-loop-cnt-limit'
lim_q(){ scoped "${LIM}" "${1}" "${2}"; }
NONE_LEFT='category[cnt-animals=0] gbqf_topic[cnt-north=0] post_tag[cnt-blue=0,cnt-red=0]'
CNT=$(fetch '' "${CNT_PAGE}")
cnt "${CNT}" "${LIM}" 'category[cnt-animals=2] gbqf_topic[cnt-north=2] post_tag[cnt-blue=1,cnt-red=1]' 'limit: a term that never applies is left out'
cnt "${CNT}" gbqf-loop-cnt-empty 'category[] gbqf_topic[] post_tag[]' 'limit: a loop with no posts lists no terms'
CNT=$(fetch "$(lim_q '%5Bmeta%5D%5Bgbqf_color%5D' 'red')" "${CNT_PAGE}")
cnt "${CNT}" "${LIM}" 'category[cnt-animals=1] gbqf_topic[cnt-north=1] post_tag[cnt-blue=0,cnt-red=1]' 'limit: a term emptied by a custom field is listed as 0'
CNT=$(fetch "$(lim_q '%5Bsearch%5D' 'nomatch')" "${CNT_PAGE}")
cnt "${CNT}" "${LIM}" "${NONE_LEFT}" 'limit: a search does not change which terms apply'
CNT=$(fetch "$(lim_q '%5Bcat%5D%5B%5D' "${DOGS}")" "${CNT_PAGE}")
cnt "${CNT}" "${LIM}" 'category[cnt-animals=2] gbqf_topic[cnt-north=0] post_tag[cnt-blue=0,cnt-red=0]' 'limit: a taxonomy selection does not change which terms apply'

# Terms are listed in tree order, and a child is indented where options stack
# (FW-17). Ash, the deepest, would come first by name.
# tree <body> <loop id> <taxonomy>  - "depth:name" per option, hidden text included.
tree(){
    printf '%s' "${1}" | python3 -c '
import html, re, sys
form = sys.stdin.read().split("data-gbqf-target-id=\"%s\"" % sys.argv[1])[1].split("</form>")[0]
field = re.split(r"gbqf-filter-field|gbqf-filter-actions", form.split("data-gbqf-taxonomy=\"%s\"" % sys.argv[2])[1])[0]
out = []
for attrs, body in re.findall(r"<(?:option|label)\b([^>]*(?:value=|gbqf-filter-option)[^>]*)>(.*?)</(?:option|label)>", field, re.S):
    text = html.unescape(re.sub(r"<[^>]*>", "", body))
    name = text.lstrip("\u00a0")
    style = re.search(r"--gbqf-depth: (\d+)", attrs)
    out.append("%d:%s" % (int(style.group(1)) if style else (len(text) - len(name)) // 3, name.strip()))
print("|".join(out))
' "${2}" "${3}"
}
# tree_is <loop id> <taxonomy> <expected> <label>
tree_is(){
    local got; got=$(tree "${CNT}" "${1}" "${2}")
    [ "${got}" = "${3}" ] && ok "tree: ${4}" || bad "tree: ${4} - expected '${3}', got '${got}'"
}
CNT=$(fetch '' "${CNT_PAGE}")
tree_is gbqf-loop-cnt-late gbqf_topic '0:Cnt North|1:Cnt Town, in Cnt North|2:Ash, in Cnt Town' 'checkboxes indent each level and name the parent'
tree_is gbqf-loop-cnt-idle gbqf_topic '0:All|0:Cnt North|1:Cnt Town|2:Ash' 'a dropdown indents each level'
tree_is "${CNT_MAIN}" gbqf_topic '0:All|0:Cnt North|0:Cnt Town|0:Ash' 'buttons take the order without the indent'

# ---------------------------------------------------------------------------
# 23. Result counts on an inherited query (FW-10, blueprint v18).
#
# The v11 archive's claimed block also owns categories. Its four posts are the
# only ones in the archive's category, so a count of the whole site shows as
# other categories or a larger number. Sections 14 and 15 cover the loop, page
# numbers, and page identity with this counting on.
# ---------------------------------------------------------------------------
echo ""
echo "23. result counts on an inherited query (page: /${AR_URL}/)"

AR=$(fetch '' "${AR_URL}")
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=4]' "inherit: counts are the archive's own posts, on every page of it"
cnt "${AR}" "${AR_CONTROL}" 'none' 'inherit: an unclaimed loop has no counts'

AR=$(fetch "$(scoped "${AR_TARGET}" '%5Bsearch%5D' 'Bravo')" "${AR_URL}")
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=1]' 'inherit: a filter applies to the counts'

AR=$(fetch '' "${AR_URL}/page/2")
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=4]' 'inherit: a later page counts the same posts'

AR=$(fetch "$(scoped "${AR_TARGET}" '%5Bmeta%5D%5Bgbqf_color%5D' 'red')" "${AR_URL}/page/2")
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=2]' 'inherit: a filter applies to the counts from a later page'

DEFAULT_CAT=$(bash ./bin/wp.sh "${SITE}" option get default_category </dev/null | tr -d '\r')
AR=$(fetch "$(scoped "${AR_TARGET}" '%5Bcat%5D%5B%5D' "${DEFAULT_CAT}")" "${AR_URL}")
expect "${AR}" "${M_INHERIT}" 0 'inherit: a category nothing on the archive has empties the loop'
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=4]' 'inherit: a selection is ignored by its own field'

AR=$(fetch 'gbqfx_constrain=1' "${AR_URL}")
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=3]' "inherit: a constraint from pre_get_posts applies to the counts"

AR=$(fetch "gbqfx_constrain=1&$(scoped "${AR_TARGET}" '%5Bmeta%5D%5Bgbqf_color%5D' 'red')" "${AR_URL}")
expect "${AR}" "${M_INHERIT}" 2 'inherit: replaying a constrained query does not narrow it'
cnt "${AR}" "${AR_TARGET}" 'category[gbqf-fixture=2]' 'inherit: counts of a filtered, constrained query'

# ---------------------------------------------------------------------------
# 24. Every custom field control (FW-8, blueprint v22).
#
# One filter block per control type, each holding the same eight fields, no loop.
# The expected control per cell is tabled in manifest.php `controls`.
#
# The selection rows send one value per field, first as a plain parameter and
# then as a list. Both filter a loop the same way, so both must show in every
# control: the value sent, whatever the control. A list of two shows both in a
# checkbox set and the first elsewhere.
# ---------------------------------------------------------------------------
CTL_PAGE='gbqf-controls'
CTL_TYPES='auto select radio buttons checkboxes text'
CTL_FIELDS='color note shape size finish style flag memo'

echo ""
echo "24. custom field controls (page: /${CTL_PAGE}/)"

# ctl <body> <block> <field>  — that control's inputs, one per line, each after
# its option label if it has one, or its select with the options.
ctl(){
    printf '%s' "${1}" | grep -o -E "(<label class=\"[^\"]*\">)?<(input|select)[^>]* name=\"gbqf\[ctl-${2}\]\[meta\]\[gbqf_${3}\](\[\])?\"[^>]*>(<option[^>]*>[^<]*</option>)*" || true
}

# kind <control>  — which control it is.
kind(){
    case "${1}" in
        *gbqf-filter-button*)   echo buttons ;;
        *'type="radio"'*)       echo radio ;;
        *'type="checkbox"'*)    echo checkbox ;;
        *'type="text"'*)        echo text ;;
        *'<select'*)            echo select ;;
        *)                      echo none ;;
    esac
}

# picked <control>  — its selected values, comma-separated, empty ones left out.
picked(){
    printf '%s' "${1}" \
        | grep -o -E "<input type=\"text\"[^>]*>|<[^>]* (checked|selected)=[^>]*>" \
        | sed -E 's/.* value="([^"]*)".*/\1/' | grep -v '^$' | paste -sd, - || true
}

# kinds <body> <block> <expected, in CTL_FIELDS order>
kinds(){
    local got='' f
    for f in ${CTL_FIELDS}; do got="${got}$(kind "$(ctl "${1}" "${2}" "${f}")") "; done
    [ "${got% }" = "${3}" ] \
        && ok "controls: '${2}' renders ${3}" \
        || bad "controls: '${2}' expected \"${3}\", got \"${got% }\""
}

CTL=$(fetch '' "${CTL_PAGE}")
kinds "${CTL}" auto       'select text select select checkbox select radio text'
kinds "${CTL}" select     'select text select select select select radio text'
kinds "${CTL}" radio      'radio text radio radio radio radio radio text'
kinds "${CTL}" buttons    'buttons text buttons buttons buttons buttons buttons text'
kinds "${CTL}" checkboxes 'select text select checkbox checkbox checkbox radio text'
kinds "${CTL}" text       'text text text text text text radio text'
kinds "${CTL}" legacy     'select none select none checkbox none radio none'
kinds "${CTL}" dup        'text none radio none none none none none'

# Without [] PHP keeps only the last ticked value; with it a single value arrives as a list.
n=$(count_re "${CTL}" '<input type="checkbox" name="gbqf\[ctl-[a-z]+\]\[meta\]\[gbqf_[a-z]+\]"')
m=$(count_re "${CTL}" '(<input type="(radio|text)"|<select)[^>]* name="gbqf\[ctl-[a-z]+\]\[meta\]\[gbqf_[a-z]+\]\[\]"')
[ "${n}" = 0 ] && [ "${m}" = 0 ] \
    && ok 'controls: only checkbox names end in []' \
    || bad "controls: ${n} checkbox name(s) lack [], ${m} single-value name(s) have it"

check_refs "${CTL}" 'controls page'

# A group named by nothing has no reference for check_refs to find, so count them.
n=$(count_re "${CTL}" 'class="gbqf-filter-field ')
fors=$(count_re "${CTL}" '<label for="[^"]*" class="gbqf-filter-label"')
ids=$(count_re "${CTL}" '<label id="[^"]*" class="gbqf-filter-label"')
groups=$(count_re "${CTL}" 'role="group" aria-labelledby="gbqf[0-9]+_(mb|acf)_')
{ [ "${n}" = 54 ] && [ $((fors + ids)) = "${n}" ] && [ "${ids}" = "${groups}" ]; } \
    && ok "controls: every field is labeled (${fors} by for, ${ids} named groups)" \
    || bad "controls: expected 54 labeled fields, got ${n} fields, ${fors} for, ${ids} label ids, ${groups} named groups"

# The unfiltered choice reads "All" in every dropdown, radio list, and button row.
n=$(count_re "${CTL}" '<option value="">|<input type="radio" [^>]*value="" ')
m=$(count_re "${CTL}" '<option value="">All</option>|<input type="radio" [^>]*value="" [^>]*><span>All</span>')
{ [ "${n}" -gt 0 ] && [ "${m}" = "${n}" ]; } \
    && ok "controls: the unfiltered choice says \"All\" (${n})" \
    || bad "controls: ${m} of ${n} unfiltered choices say \"All\""

# all_picked <body> <label> <finish in checkbox sets> <field=value>...
all_picked(){
    local body="${1}" label="${2}" multi="${3}" t pair f want c got wrong=''
    shift 3
    for t in ${CTL_TYPES}; do
        for pair in "${@}"; do
            f="${pair%%=*}"; want="${pair#*=}"
            c=$(ctl "${body}" "${t}" "${f}")
            [ "${f}" != finish ] || [ "$(kind "${c}")" != checkbox ] || want="${multi}"
            got=$(picked "${c}")
            [ "${got}" = "${want}" ] || wrong="${wrong} ${t}/${f}=\"${got}\""
        done
    done
    [ -z "${wrong}" ] && ok "controls: ${label}" || bad "controls: ${label}, but:${wrong}"
}

all_picked "${CTL}" 'nothing is selected without a filter' '' color= note= shape= size= finish= style= flag= memo=

VALUES='color=blue note=hello shape=round size=large finish=gloss style=plain flag=0 memo=hello'
one=''; list=''
for t in ${CTL_TYPES}; do
    for pair in ${VALUES}; do
        one="${one}&$(scoped "ctl-${t}" "%5Bmeta%5D%5Bgbqf_${pair%%=*}%5D" "${pair#*=}")"
        list="${list}&$(scoped "ctl-${t}" "%5Bmeta%5D%5Bgbqf_${pair%%=*}%5D%5B%5D" "${pair#*=}")"
    done
    list="${list}&$(scoped "ctl-${t}" '%5Bmeta%5D%5Bgbqf_finish%5D%5B%5D' 'satin')"
done

CTL_ONE=$(fetch "${one#&}" "${CTL_PAGE}")
# shellcheck disable=SC2086
all_picked "${CTL_ONE}" 'a plain value shows in every control' 'gloss' ${VALUES}
CTL_LIST=$(fetch "${list#&}" "${CTL_PAGE}")
# shellcheck disable=SC2086
all_picked "${CTL_LIST}" 'a listed value shows in every control' 'gloss,satin' ${VALUES}

# The field's own empty choice filters nothing, as the unfiltered choice does.
for pair in 'select 1' 'radio 1' 'buttons 1' 'checkboxes 0'; do
    t="${pair% *}"; want="${pair#* }"
    n=$(count_re "$(ctl "${CTL}" "${t}" style)" 'value=""')
    [ "${n}" = "${want}" ] \
        && ok "controls: '${t}' offers ${n} empty choice(s) for a field that defines its own" \
        || bad "controls: '${t}' offers ${n} empty choices for a field that defines its own, expected ${want}"
done
for t in select radio buttons; do
    n=$(count_re "$(ctl "${CTL}" "${t}" shape)" 'value=""')
    [ "${n}" = 1 ] \
        && ok "controls: Meta Box '${t}' offers one empty choice for a field that defines its own" \
        || bad "controls: Meta Box '${t}' offers ${n} empty choices, expected 1"
done

# ---------------------------------------------------------------------------
# 25. An integration turned off in Settings (FW-18).
#
# Its controls do not render and its fields cannot filter; the other
# integration is unaffected. schema.php turns one off for a single request.
# ---------------------------------------------------------------------------
echo ""
echo "25. integration turned off (pages: /${CTL_PAGE}/, /${PAGE}/)"

for pair in 'metabox metabox acf' 'acf acf metabox'; do
    read -r off gone kept <<<"${pair}"
    OFF=$(fetch "gbqfx_off=${off}" "${CTL_PAGE}")
    n=$(count_re "${OFF}" "gbqf-filter-field gbqf-filter-${gone} ")
    m=$(count_re "${OFF}" "gbqf-filter-field gbqf-filter-${kept} ")
    { [ "${n}" = 0 ] && [ "${m}" -gt 0 ]; } \
        && ok "off: '${off}' renders none of its fields, and ${m} of the other's" \
        || bad "off: '${off}' renders ${n} of its fields (expected 0) and ${m} of the other's"
done

OFF=$(fetch 'gbqfx_off=metabox&gbqf%5Bgbqf-loop-scoped%5D%5Bmeta%5D%5Bgbqf_color%5D=red')
expect "${OFF}" "${M_SCOPED}" 4 'off: a Meta Box value filters nothing'
OFF=$(fetch 'gbqfx_off=acf&gbqf%5Bgbqf-alias%5D%5Bmeta%5D%5Bgbqf_size%5D=large')
expect "${OFF}" "${M_CLASSMATCH}" 4 'off: an ACF value filters nothing'

echo ""
if [ "${FAIL}" -gt 0 ]; then
    echo -e "\033[31m[X]\033[0m ${FAIL} failed, ${PASS} passed"
    exit 1
fi
echo -e "\033[32m[OK]\033[0m ${PASS} passed"
