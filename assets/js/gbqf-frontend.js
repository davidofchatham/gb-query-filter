(function () {
    function initGBQFFilters() {
        var filterBlocks = document.querySelectorAll('.gbqf-query-filter-block');

        if (!filterBlocks.length) {
            return;
        }

        filterBlocks.forEach(function (filterEl) {
            // targetId finds the Query Loop (the id as the author wrote it); scopeId is the
            // URL namespace PHP reads. Markup without a scope id falls back to targetId.
            var targetId = filterEl.getAttribute('data-gbqf-target-id') || '';
            var scopeId = filterEl.getAttribute('data-gbqf-scope-id') || targetId;
            var autoApplyFlag = filterEl.getAttribute('data-gbqf-auto-apply');
            var autoApply = autoApplyFlag === '1';
            var ajaxEnabled = filterEl.getAttribute('data-gbqf-enable-ajax') !== '0';

            var targetQueryEl = null;
            var ajaxSubmit = null;
            var inFlight = null;
            var resetLink = null;
            var statusEl = filterEl.querySelector('.gbqf-status');
            var announceTimer = null;
            var ANNOUNCE_DELAY = 700;

            /**
             * Finds the target Query Loop in a document. A 'gb-query-' target is a
             * GenerateBlocks unique class, so the class is tried first; any other
             * target is a custom anchor, so the ID is tried first.
             * CSS.escape: a valid ID such as '2024-projects' is not a valid bare
             * selector, and querySelector would throw.
             */
            function findTarget( root ) {
                var id  = '#' + CSS.escape( targetId );
                var cls = '.' + CSS.escape( targetId );
                return targetId.indexOf( 'gb-query-' ) === 0
                    ? ( root.querySelector( cls ) || root.querySelector( id ) )
                    : ( root.querySelector( id ) || root.querySelector( cls ) );
            }

            if (targetId) {
                targetQueryEl = findTarget( document );

                if (targetQueryEl) {
                    if (window.GBQF_DEBUG) {
                        console.log('GBQF: Linked filter block → Query Loop:', {
                            filterBlock: filterEl,
                            targetId: targetId,
                            queryElement: targetQueryEl,
                            autoApply: autoApply
                        });
                    }
                } else {
                    if (window.GBQF_DEBUG) {
                        console.warn(
                            'GBQF: Target ID set but no matching element found on the page.',
                            { filterBlock: filterEl, targetId: targetId }
                        );
                    }
                }
            } else {
                if (window.GBQF_DEBUG) {
                    console.warn(
                        'GBQF: No target ID set for this filter block. Filtering will still work via URL, but Query Loop is not explicitly linked.',
                        { filterBlock: filterEl }
                    );
                }
            }

            /**
             * Returns true if a URLSearchParams key belongs to THIS filter block.
             * Handles both scoped (gbqf[targetId][...]) and flat (gbqf_*) formats.
             */
            function isOwnGbqfKey( key ) {
                return scopeId
                    ? key.indexOf( 'gbqf[' + scopeId + ']' ) === 0
                    : key.indexOf( 'gbqf_' ) === 0;
            }

            /**
             * Removes all GBQF params belonging to this filter block from a URLSearchParams.
             * Mutates params in place.
             */
            function removeOwnGbqfParams( params ) {
                var keysToDelete = [];
                params.forEach( function ( _v, key ) {
                    if ( isOwnGbqfKey( key ) ) {
                        keysToDelete.push( key );
                    }
                } );
                keysToDelete
                    .filter( function ( v, i, a ) { return a.indexOf( v ) === i; } )
                    .forEach( function ( key ) { params.delete( key ); } );
            }

            /**
             * Drops the archive page (`/page/N/`) from a URL's path, in place: an
             * archive pages through its path, and a changed filter set may not have
             * that page. Mirrors Params::PAGE_PATH_PATTERN in class-gbqf-params.php.
             */
            function removePagePath( url ) {
                url.pathname = url.pathname.replace( /\/page\/\d+\/?$/, '/' );
            }

            /**
             * Removes the target Query's pagination param (query-{uniqueId}-page) so a
             * filter change or Reset lands on page 1 instead of a page that may no
             * longer exist. The uniqueId comes from the target's own gb-query-{id}
             * class (works for custom-anchor targets too); with no such class, every
             * query-*-page key goes. Other Queries' pagination is otherwise untouched.
             * Mutates params in place.
             */
            function removePageParams( params ) {
                // An inheriting Query pages through core's `paged`, whoever the target is.
                params.delete( 'paged' );
                // GB uniqueIds are 8 characters; a longer or shorter gb-query-* class is a
                // user class, and more than one match is ambiguous. Either way, strip all.
                var ids = [];
                if ( targetQueryEl ) {
                    Array.prototype.forEach.call( targetQueryEl.classList, function ( cls ) {
                        var m = /^gb-query-([A-Za-z0-9]{8})$/.exec( cls );
                        if ( m ) {
                            ids.push( m[1] );
                        }
                    } );
                }
                var pageKey = 1 === ids.length ? 'query-' + ids[0] + '-page' : null;
                if ( pageKey ) {
                    params.delete( pageKey );
                    return;
                }
                var keys = [];
                params.forEach( function ( _v, key ) {
                    // Mirrors Params::PAGE_KEY_PATTERN in class-gbqf-params.php.
                    if ( /^query(?:-.+)?-page$/.test( key ) ) {
                        keys.push( key );
                    }
                } );
                keys.forEach( function ( key ) { params.delete( key ); } );
            }

            // IMPORTANT: Do NOT bail out if targetQueryEl is missing.
            // Auto-apply and Enter-to-submit should still work because they
            // only submit the form and rely on PHP/pre_get_posts + URL params.
            var form = filterEl.querySelector('form.gbqf-filter-form');
            if (form) {
                resetLink = form.querySelector('.gbqf-filter-reset');
            }

            var toggleResetVisibility = function () {
                if (!resetLink) {
                    return;
                }
                var formData = new FormData(form);
                var hasValue = false;
                formData.forEach(function (value) {
                    if (value !== null && value !== undefined && String(value).trim() !== '') {
                        hasValue = true;
                    }
                });
                if (hasValue) {
                    resetLink.classList.remove('is-hidden');
                } else {
                    resetLink.classList.add('is-hidden');
                }
            };

            // Recompute this block's reset href from the live URL so it removes only
            // this block's params, preserving any other scoped filters in the URL.
            // Called after AJAX replaceState (on all blocks via GBQF_resetUpdaters).
            var updateResetUrl = function () {
                if (!resetLink) {
                    return;
                }
                var currentUrl = new URL(window.location.href);
                // Strip any URL fragment that may have been introduced by double-encoded
                // ampersands (e.g. &#038; decoded by the browser as a fragment marker).
                currentUrl.hash = '';
                var params = new URLSearchParams(currentUrl.search);
                removeOwnGbqfParams( params );
                removePageParams( params );
                removePagePath( currentUrl );
                currentUrl.search = params.toString();
                resetLink.setAttribute('href', currentUrl.toString());
            };

            // Register so every AJAX submit on any block refreshes all reset links.
            window.GBQF_resetUpdaters = window.GBQF_resetUpdaters || [];
            window.GBQF_resetUpdaters.push(updateResetUrl);

            var showCounts = filterEl.getAttribute('data-gbqf-show-counts') === '1';
            var limitOptions = filterEl.getAttribute('data-gbqf-limit-options') === '1';
            var counts = null;
            // Taxonomies whose every term is on every post of the unfiltered loop.
            var cannotNarrow = [];
            // True while the counts lag the pending selections, so no option is emptied by them.
            var stale = false;
            var lastState = '';
            // Moves on every change and submit; an answer to an older one is ignored.
            var optionsSeq = 0;

            // Every option a dropdown was rendered with, in order: removed ones
            // leave the DOM, because hiding an <option> with CSS is unreliable.
            var allOptions = new Map();
            filterEl.querySelectorAll('[data-gbqf-taxonomy] select').forEach(function (select) {
                allOptions.set( select, Array.prototype.slice.call( select.options ) );
            });

            // Applies the loop's counts to the options, without re-rendering the
            // form, so focus and pending input survive. A field whose taxonomy the
            // loop does not count is left alone. With limitOptions, a listed term
            // at 0 is emptied by the filters and an omitted one never applies. A
            // field that cannot narrow the loop shows only while it has a selection.
            function updateOptions() {
                if (!counts) {
                    return;
                }
                var focused = document.activeElement;
                filterEl.querySelectorAll('[data-gbqf-taxonomy]').forEach(function (field) {
                    var taxonomy = field.getAttribute('data-gbqf-taxonomy');
                    var terms = counts[ taxonomy ];
                    if (!terms) {
                        return;
                    }
                    var select = field.querySelector('select');
                    var controls = select ? allOptions.get( select ) : field.querySelectorAll('.gbqf-filter-option input');
                    var anyLeft = false;
                    var anySelected = false;
                    var next = null;

                    // Backwards, so a restored option goes in before the one after it.
                    for (var i = controls.length - 1; i >= 0; i--) {
                        var control = controls[i];
                        var applies = true;
                        var empty = false;
                        var kept = true; // Selected or focused: stays usable.

                        if (control.value) { // Not "All".
                            var text = select ? control : control.nextElementSibling;
                            if (showCounts) {
                                if (!text.hasAttribute('data-gbqf-label')) {
                                    text.setAttribute('data-gbqf-label', text.textContent);
                                }
                                text.textContent = text.getAttribute('data-gbqf-label') + ' (' + (terms[ control.value ] || 0) + ')';
                            }
                            applies = Object.prototype.hasOwnProperty.call( terms, control.value );
                            empty = !applies || (!stale && !terms[ control.value ]);
                            var selected = select ? control.selected : control.checked;
                            kept = selected || control === focused;
                            anySelected = anySelected || selected;
                            anyLeft = anyLeft || applies || kept;
                        }

                        if (!limitOptions) {
                            continue;
                        }
                        if (!select) {
                            control.parentNode.hidden = !kept && !applies;
                            control.disabled = !kept && empty;
                        } else if (kept || !empty) {
                            if (control.parentNode !== select) {
                                select.insertBefore( control, next );
                            }
                            next = control;
                        } else {
                            control.remove();
                        }
                    }

                    if (limitOptions) {
                        if (select) { // Only "All" left.
                            select.disabled = select.options.length === 1 && select !== focused;
                        }
                        var useful = anyLeft && cannotNarrow.indexOf( taxonomy ) === -1;
                        field.hidden = !useful && !anySelected && !field.contains( focused );
                    }
                });
            }

            function applyCounts( loop ) {
                try {
                    counts = JSON.parse( loop.getAttribute('data-gbqf-counts') ) || counts;
                } catch (e) {
                    return;
                }
                cannotNarrow = ( loop.getAttribute('data-gbqf-cannot-narrow') || '' ).split( ' ' );
                stale = false;
                updateOptions();
                lastState = optionState();
            }

            // Each counted option's number and availability, to tell whether a refresh changed any.
            function optionState() {
                var state = [];
                filterEl.querySelectorAll('[data-gbqf-taxonomy]').forEach(function (field) {
                    var select = field.querySelector('select');
                    var controls = select ? allOptions.get( select ) : field.querySelectorAll('.gbqf-filter-option input');
                    Array.prototype.forEach.call( controls, function (control) {
                        state.push( select
                            ? [ control.textContent, control.parentNode === select ]
                            : [ control.nextElementSibling.textContent, control.disabled, control.parentNode.hidden ] );
                    } );
                });
                return JSON.stringify( state );
            }

            if (targetQueryEl) {
                applyCounts( targetQueryEl );
            }

            if (limitOptions) {
                filterEl.addEventListener('change', updateOptions);
                // Deferred: activeElement is <body> while focus is moving.
                filterEl.addEventListener('focusout', function () {
                    setTimeout( updateOptions, 0 );
                });
            }

            // PHP renders the Reset href without knowing the Query's uniqueId, so it
            // clears every pagination key. Narrow it to this target's key now.
            updateResetUrl();

            // The page's URL with this block's pending form values, on page 1.
            function pendingUrl() {
                var formData = new FormData(form);
                var requestUrl = new URL(window.location.href);
                // Strip any URL fragment that may have been introduced by double-encoded
                // ampersands (e.g. &#038; decoded by the browser as a fragment marker).
                requestUrl.hash = '';
                var params = new URLSearchParams(requestUrl.search); // Start with EXISTING URL params

                // Remove stale params for THIS filter block only. A previous page-reload
                // may have left indexed keys (e.g. gbqf[id][tax][foo][0]=31) that differ
                // from the form's [] keys and would prevent clearing the filter via AJAX.
                removeOwnGbqfParams( params );

                // A new filter set starts at page 1; a stale page key can point past the
                // end of the new results and render an empty loop.
                removePageParams( params );
                removePagePath( requestUrl );

                // Append fresh form values. Use append (not set) so multiple checkbox
                // values with the same name are all included. Skip empty strings so
                // cleared text inputs and "All" select options don't pollute the URL.
                formData.forEach(function (value, key) {
                    if (String(value).trim() !== '') {
                        params.append(key, value);
                    }
                });

                requestUrl.search = params.toString();

                return requestUrl;
            }

            // With an Apply button, each change refreshes the options for the pending
            // selections. The results, the URL, and Reset wait for Apply, and a failed
            // refresh only leaves every option selectable: it never submits the form.
            if (!autoApply && (showCounts || limitOptions) && form && targetQueryEl && window.fetch && window.DOMParser) {
                var REFRESH_DELAY = 300;
                var refreshTimer = null;
                var optionsTimer = null;
                var refreshController = null;
                var unannounced = false; // Outlives a message cancelled by the next change.
                var message = statusEl ? statusEl.getAttribute('data-gbqf-options-updated') : '';

                // Bound before ajaxSubmit, so a submit bumps the sequence before it is read.
                var cancelRefresh = function () {
                    optionsSeq++;
                    clearTimeout( refreshTimer );
                    clearTimeout( optionsTimer );
                    if (refreshController) {
                        refreshController.abort();
                    }
                };

                var refresh = function (url) {
                    var seq = optionsSeq;
                    refreshController = window.AbortController ? new AbortController() : null;

                    fetch(url, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        signal: refreshController ? refreshController.signal : undefined
                    })
                        .then(function (resp) {
                            if (!resp.ok) {
                                throw new Error('GBQF: HTTP ' + resp.status);
                            }
                            return resp.text();
                        })
                        .then(function (html) {
                            var fresh = findTarget( new DOMParser().parseFromString(html, 'text/html') );
                            if (seq !== optionsSeq || !fresh || !fresh.hasAttribute('data-gbqf-counts')) {
                                return;
                            }
                            var before = lastState;
                            applyCounts( fresh );
                            unannounced = unannounced || before !== lastState;
                            if (unannounced && message) {
                                optionsTimer = setTimeout(function () {
                                    unannounced = false;
                                    statusEl.textContent = message;
                                }, ANNOUNCE_DELAY);
                            }
                        })
                        .catch(function (err) {
                            if (window.GBQF_DEBUG && err.name !== 'AbortError') {
                                console.warn('GBQF: options not refreshed.', err);
                            }
                        });
                };

                form.addEventListener('change', function () {
                    cancelRefresh();
                    // Emptied first, so the same message is announced again.
                    if (statusEl && statusEl.textContent === message) {
                        statusEl.textContent = '';
                    }
                    stale = true;
                    updateOptions();
                    // Read now: text typed during the delay is not committed yet.
                    refreshTimer = setTimeout( refresh, REFRESH_DELAY, pendingUrl().toString() );
                });
                form.addEventListener('submit', function () {
                    cancelRefresh();
                    unannounced = false;
                });
            }

            // If we have a target element and fetch support, use AJAX to swap results.
            if (ajaxEnabled && form && targetQueryEl && window.fetch && window.DOMParser) {
                ajaxSubmit = function (event) {
                    if (event) {
                        event.preventDefault();
                    }

                    var requestUrl = pendingUrl();
                    var seq = optionsSeq;

                    if (targetQueryEl) {
                        targetQueryEl.classList.add('gbqf-loading');
                        targetQueryEl.setAttribute('aria-busy', 'true');
                    }

                    // Abort the previous request: if it answered last it would overwrite
                    // the newer results, and the URL would disagree with what is shown.
                    if (inFlight && window.AbortController) {
                        inFlight.abort();
                    }
                    // A new request cancels a pending announcement and empties the region, so
                    // a burst of changes is announced once, after the last one lands.
                    clearTimeout(announceTimer);
                    if (statusEl) {
                        statusEl.textContent = '';
                    }

                    var controller = window.AbortController ? new AbortController() : null;
                    inFlight = controller;

                    fetch(requestUrl.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controller ? controller.signal : undefined
                    })
                        .then(function (resp) {
                            // fetch resolves on 404/500 too; an error page has no loop to
                            // swap in, so fall back to a full submit via the catch below.
                            if (!resp.ok) {
                                throw new Error('GBQF: HTTP ' + resp.status);
                            }
                            return resp.text();
                        })
                        .then(function (html) {
                            var parser = new DOMParser();
                            var doc = parser.parseFromString(html, 'text/html');
                            var fresh = findTarget( doc );

                            // No loop in the response (an error template, a changed page):
                            // keeping the old results while the URL changes would lie, so
                            // fall back to a full submit via the catch below.
                            if (!fresh) {
                                throw new Error('GBQF: no target in response');
                            }

                            // The swap removes whatever the user had focused inside the loop,
                            // which drops focus to <body>; remember it to put focus back.
                            var prevFocus = document.activeElement;
                            var focusWasInLoop = !!prevFocus && targetQueryEl.contains(prevFocus);

                            targetQueryEl.innerHTML = fresh.innerHTML;
                            // A change made since this submit has its own refresh coming.
                            if (seq === optionsSeq) {
                                applyCounts( fresh );
                            }

                            if (window.history && window.history.replaceState) {
                                window.history.replaceState({}, '', requestUrl.toString());
                            }

                            // Refresh reset href on ALL filter blocks so each one
                            // removes only its own params from the now-updated URL.
                            if (window.GBQF_resetUpdaters) {
                                window.GBQF_resetUpdaters.forEach(function (fn) { fn(); });
                            }

                            toggleResetVisibility();

                            // Focus stays where the user is. Only when the swap or the Reset
                            // toggle removed the focused element does it move: to the loop,
                            // or else to the form, never to <body>.
                            // A hidden element keeps activeElement until the next frame, so test Reset directly.
                            var focusLost = document.activeElement === document.body ||
                                (prevFocus === resetLink && resetLink.classList.contains('is-hidden'));
                            if (prevFocus && prevFocus !== document.body && focusLost) {
                                var anchor = focusWasInLoop ? targetQueryEl : form;
                                if (!anchor.hasAttribute('tabindex')) {
                                    anchor.setAttribute('tabindex', '-1');
                                    // Programmatic focus only: leave no extra focus target behind.
                                    anchor.addEventListener('blur', function () {
                                        anchor.removeAttribute('tabindex');
                                    }, { once: true });
                                }
                                anchor.focus({ preventScroll: true });
                            }

                            // The live region, one announcement per burst of changes. The text
                            // comes from the fetched loop; without it, the generic fallback.
                            if (statusEl) {
                                var status = fresh.getAttribute('data-gbqf-status') || statusEl.getAttribute('data-gbqf-fallback') || '';
                                clearTimeout(announceTimer);
                                announceTimer = setTimeout(function () {
                                    statusEl.textContent = status;
                                }, ANNOUNCE_DELAY);
                            }
                        })
                        .catch(function (err) {
                            // An aborted request was replaced by a newer one; that one decides.
                            if (err && err.name === 'AbortError') {
                                return;
                            }
                            form.submit();
                        })
                        .finally(function () {
                            // Only the latest request clears the loading state.
                            if (inFlight !== controller) {
                                return;
                            }
                            inFlight = null;
                            targetQueryEl.classList.remove('gbqf-loading');
                            targetQueryEl.removeAttribute('aria-busy');
                        });
                };

                form.addEventListener('submit', ajaxSubmit);
            }

            if (autoApply) {
                if (!form) {
                    return;
                }

                var submitForm = function () {
                    if (ajaxSubmit) {
                        ajaxSubmit();
                        return;
                    }
                    form.submit();
                };

                // Auto-apply for checkboxes / radios.
                var toggles = form.querySelectorAll('input[type="checkbox"], input[type="radio"]');
                toggles.forEach(function (input) {
                    input.addEventListener('change', submitForm);
                    input.addEventListener('change', toggleResetVisibility);
                });

                // Auto-apply for selects (e.g. Meta Box select field).
                var selects = form.querySelectorAll('select');
                selects.forEach(function (select) {
                    select.addEventListener('change', submitForm);
                    select.addEventListener('change', toggleResetVisibility);
                });

                // Text inputs (search, Meta Box text fallback, etc.): submit on Enter.
                var textInputs = form.querySelectorAll(
                    'input[type="text"], input[type="search"], input[type="email"], input[type="number"], input[type="url"]'
                );

                textInputs.forEach(function (input) {
                    input.addEventListener('keydown', function (event) {
                        var key = event.key || event.keyCode;
                        if (key === 'Enter' || key === 'Return' || key === 13) {
                            event.preventDefault();
                            submitForm();
                        }
                    });
                    input.addEventListener('input', toggleResetVisibility);
                });

                // NOTE: no auto-submit on every keystroke; only on change/Enter.
            }

            if (form) {
                toggleResetVisibility();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGBQFFilters);
    } else {
        initGBQFFilters();
    }
})();
