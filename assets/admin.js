(function ($) {
    "use strict";

    $(function () {
        // 1. Initialize WordPress Color Picker
        if (typeof $.fn.wpColorPicker === "function") {
            $('.color-field').wpColorPicker();
        }

        // 2. Select All Checkboxes for Cron Events Bulk Action
        var $selectAll = $('#cron-select-all');
        if ($selectAll.length) {
            $selectAll.on('change', function () {
                var checked = $(this).prop('checked');
                $('input[name="cron_events[]"]').prop('checked', checked);
            });
        }

        // 3. Confirmations for destructive or bulk actions.
        //    [data-confirm] covers anything that opts in by carrying its own
        //    wording, which is what lets the PHP side stay free of inline
        //    onclick handlers.
        $(document).on('click', '.submitdelete, .button-link-delete, [data-confirm]', function (e) {
            var msg = $(this).attr('data-confirm') || 'Are you sure you want to perform this destructive action?';
            if (!confirm(msg)) {
                e.preventDefault();
                return false;
            }
        });

        // 4. Disable buttons on form submission to prevent double clicks
        $('form').on('submit', function () {
            var $submitButtons = $(this).find('input[type="submit"], button[type="submit"]');
            setTimeout(function () {
                $submitButtons.prop('disabled', true).addClass('button-disabled');
            }, 50);
        });

        // 5. Instant settings quick-search filter on the settings tabs.
        //
        //    Group headings are hidden along with their cards, so filtering
        //    never leaves a heading standing over nothing, and a search that
        //    matches nothing says so instead of showing a blank page.
        var $quickSearch = $('#dango-settings-quick-search');
        if ($quickSearch.length) {
            var $panel = $('.dango-panel');
            var $empty = $('<p class="dango-search-empty"></p>').hide();
            $panel.prepend($empty);

            // What a person can see: the "?" bubbles hold long help text
            // ("recommended", "WordPress"...) that matched nearly every row.
            var visibleText = function ($el) {
                var $copy = $el.clone();
                $copy.find('.dango-help-bubble, .dango-help').remove();
                return $copy.text().toLowerCase();
            };

            var matchCard = function ($card, q) {
                // A card matches on its own title and description as well as
                // on its fields, so searching for a module name finds it.
                return visibleText($card).indexOf(q) !== -1;
            };

            $quickSearch.on('input', function () {
                var q = $(this).val().toLowerCase().trim();
                var $cards = $('.dango-setting-card, .dango-card');
                var shown = 0;

                if (!q) {
                    $cards.show();
                    $('.form-table tr, .dango-setting-subgroup, .dango-group-heading, .dango-module-part, .dango-module-block').show();
                    $empty.hide();
                    showElsewhere('');
                    return;
                }

                // Frames hidden by the previous search are shown again first, or
                // their cards could never count as visible below.
                $('.dango-module-block').show();

                $cards.each(function () {
                    var $card = $(this);
                    if (matchCard($card, q)) {
                        shown++;
                        $card.show();
                        $card.find('.dango-setting-subgroup').show();
                        // Only narrow to matching rows when the match is inside
                        // the fields; a card matched by its own title keeps all
                        // of its rows, which is what someone searching for the
                        // module by name is looking for.
                        var rowHit = false;
                        $card.find('.form-table tr').each(function () {
                            var hit = visibleText($(this)).indexOf(q) !== -1;
                            rowHit = rowHit || hit;
                            $(this).toggle(hit);
                        });
                        if (!rowHit) {
                            $card.find('.form-table tr').show();
                        } else {
                            // A sub-group left with no matching row goes too,
                            // rather than standing as a heading over nothing.
                            $card.find('.dango-setting-subgroup').each(function () {
                                var $g = $(this);
                                $g.toggle($g.find('.form-table tr:visible').length > 0);
                            });
                        }
                    } else {
                        $card.hide();
                    }
                });

                // Drop a group heading whose cards are all hidden.
                $('.dango-group-heading').each(function () {
                    var $heading = $(this);
                    var visible = $heading.nextUntil('.dango-group-heading', '.dango-setting-card:visible').length;
                    $heading.toggle(visible > 0);
                });

                // The same for a part heading inside a module, and for the
                // module's frame itself.
                $('.dango-module-part').each(function () {
                    var $part = $(this);
                    $part.toggle($part.nextUntil('.dango-module-part', '.dango-setting-card:visible').length > 0);
                });
                $('.dango-module-block').each(function () {
                    var $block = $(this);
                    $block.toggle($block.children('.dango-setting-card:visible').length > 0);
                });

                var noMatch = (window.dangoUtilities && dangoUtilities.i18n.noSearch) || 'Nothing on this tab matches \u201c%s\u201d.';
                $empty
                    .text(noMatch.replace('%s', $(this).val().trim()))
                    .toggle(shown === 0);
                showElsewhere(q);
            });

            // Matches on the other tabs. The list of their setting names comes
            // from the server once, on the first search, and is cached there.
            var $elsewhere = $('#dango-search-elsewhere');
            var index = null, loading = false, pending = '';
            var thisTab = new URLSearchParams(window.location.search).get('tab') || '';
            function showElsewhere(q) {
                pending = q;
                if (!$elsewhere.length) { return; }
                if (!q || q.length < 2) { $elsewhere.prop('hidden', true).empty(); return; }
                if (index === null) {
                    if (!loading && window.dangoUtilities) {
                        loading = true;
                        $.post(dangoUtilities.ajaxUrl, { action: 'dango_utilities_search_index', nonce: dangoUtilities.indexNonce })
                            .done(function (r) { index = (r && r.success && r.data) ? r.data : {}; showElsewhere(pending); })
                            .fail(function () { index = {}; });
                    }
                    return;
                }
                $elsewhere.empty();
                var found = 0;
                Object.keys(index).forEach(function (tab) {
                    if (tab === thisTab) { return; }
                    var hits = (index[tab].items || []).filter(function (t) { return t.toLowerCase().indexOf(q) !== -1; }).length;
                    if (!hits) { return; }
                    $elsewhere.append(found ? ' \u00b7 ' : document.createTextNode(((dangoUtilities.i18n && dangoUtilities.i18n.elsewhere) || 'Also on other tabs:') + ' '));
                    $('<a>').attr('href', index[tab].url + '&dango_q=' + encodeURIComponent(q)).text(index[tab].label + ' (' + hits + ')').appendTo($elsewhere);
                    found++;
                });
                $elsewhere.prop('hidden', found === 0);
            }

            // Arriving from another tab's "also on" link: run that search here.
            var preset = new URLSearchParams(window.location.search).get('dango_q');
            if (preset) { $quickSearch.val(preset).trigger('input'); }
        }

        // 6. Instant keyword filter on the Search Report tables
        var $termFilter = $('#dango-search-term-filter');
        if ($termFilter.length) {
            $termFilter.on('input', function () {
                var q = $(this).val().toLowerCase().trim();
                var matches = 0;
                $('.dango-search-table tbody tr').each(function () {
                    var term = $(this).find('td.dango-term-cell').text().toLowerCase();
                    var hit = !q || term.indexOf(q) !== -1;
                    $(this).toggle(hit);
                    if (hit) {
                        matches++;
                    }
                });
                $('#dango-filter-count').text(q ? matches + ' matching terms' : '');
            });
        }

        // 7. Add/remove weight-based shipping bands
        var bandsBody = document.querySelector('#dango-shipping-bands tbody');
        var addBand = document.getElementById('dango-add-band');
        if (bandsBody && addBand) {
            var bindRemove = function (row) {
                var btn = row.querySelector('.dango-band-remove');
                if (btn) {
                    btn.addEventListener('click', function () {
                        if (bandsBody.rows.length > 1) {
                            row.remove();
                        }
                    });
                }
            };
            Array.prototype.forEach.call(bandsBody.rows, bindRemove);
            addBand.addEventListener('click', function () {
                var last = bandsBody.rows[bandsBody.rows.length - 1];
                var clone = last.cloneNode(true);
                Array.prototype.forEach.call(clone.querySelectorAll('input'), function (i) {
                    i.value = '';
                });
                bandsBody.appendChild(clone);
                bindRemove(clone);
            });
        }

        // 8. Warn before leaving a settings tab with unsaved edits.
        //
        //    The tabs are links, so clicking one mid-edit used to discard the
        //    changes silently — easy to do, and there was no way to tell it
        //    had happened.
        var $settingsForm = $('.dango-utilities-wrap form').filter(function () {
            return $(this).find('input[name="_dango_current_tab"]').length > 0;
        });
        if ($settingsForm.length) {
            var dirty = false;
            var form = $settingsForm[0];

            // Native listeners, and only on trusted events. jQuery-triggered
            // changes — which is how the colour picker and other widgets set
            // their fields while initialising — must not count as an edit, or
            // the page asks about unsaved changes the moment it loads.
            ['change', 'input'].forEach(function (type) {
                form.addEventListener(type, function (e) {
                    if (e.isTrusted) {
                        dirty = true;
                    }
                }, true);
            });

            form.addEventListener('submit', function () {
                dirty = false;
            });

            window.addEventListener('beforeunload', function (e) {
                if (dirty) {
                    // Browsers show their own wording; the handler only has to
                    // cancel the event to get the prompt.
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        }

        // 9. Help bubbles, drawn in one floating layer on <body>.
        //
        //    Positioned inside its "?", a bubble was clipped by the admin menu:
        //    the "?" sits a few pixels from the sidebar, the bubble was centred
        //    on it, and it was stacked below the menu. Here it is placed
        //    against the viewport, kept clear of the menu and the admin bar, and
        //    flipped below the "?" when there is no room above.
        var $helps = $('.dango-help');
        if ($helps.length) {
            document.documentElement.classList.add('dango-js-help');

            var tip = document.createElement('div');
            tip.className = 'dango-help-bubble dango-help-floating';
            tip.id = 'dango-help-floating';
            tip.setAttribute('role', 'tooltip');
            document.body.appendChild(tip);

            var current = null;
            var lastPointer = 'mouse';
            var shownAt = 0;
            document.addEventListener('pointerdown', function (e) {
                lastPointer = e.pointerType || 'mouse';
            }, true);

            var placeTip = function (el) {
                var gap = 10;
                var edge = 12;
                var r = el.getBoundingClientRect();
                var vw = document.documentElement.clientWidth;
                var minLeft = edge;
                var minTop = edge;

                // Keep clear of the admin menu while it is a fixed sidebar. On
                // narrow screens it is an overlay, and hidden, so it is ignored.
                var menu = document.getElementById('adminmenuwrap');
                if (menu && vw > 782) {
                    var mr = menu.getBoundingClientRect();
                    if (mr.width > 0 && mr.right > 0) {
                        minLeft = Math.max(minLeft, mr.right + edge);
                    }
                }
                var bar = document.getElementById('wpadminbar');
                if (bar) {
                    minTop = Math.max(minTop, bar.getBoundingClientRect().bottom + edge);
                }

                var w = tip.offsetWidth;
                var h = tip.offsetHeight;
                var centre = r.left + r.width / 2;
                var left = Math.min(Math.max(centre - w / 2, minLeft), Math.max(minLeft, vw - w - edge));
                var top = r.top - h - gap;
                var below = top < minTop;
                if (below) {
                    top = r.bottom + gap;
                }

                tip.classList.toggle('is-below', below);
                tip.style.left = Math.round(left) + 'px';
                tip.style.top = Math.round(top) + 'px';
                tip.style.setProperty('--dango-arrow-x', Math.round(Math.min(Math.max(centre - left, 12), w - 12)) + 'px');
            };

            var showTip = function (el) {
                var source = el.querySelector('.dango-help-bubble');
                if (!source) {
                    return;
                }
                if (current !== el) {
                    shownAt = Date.now();
                }
                current = el;
                tip.innerHTML = source.innerHTML;
                tip.classList.add('is-visible');
                el.setAttribute('aria-describedby', tip.id);
                placeTip(el);
            };

            var hideTip = function () {
                if (current) {
                    current.removeAttribute('aria-describedby');
                }
                current = null;
                tip.classList.remove('is-visible');
            };

            $(document)
                .on('mouseenter focusin', '.dango-help', function () {
                    showTip(this);
                })
                .on('mouseleave focusout', '.dango-help', hideTip)
                .on('click', '.dango-help', function (e) {
                    // Touch screens have no hover: a tap toggles the bubble.
                    // A mouse click leaves it to hover, or a click right after
                    // hovering would close the bubble it just opened.
                    e.preventDefault();
                    if ('touch' !== lastPointer) {
                        return;
                    }
                    // The same tap has already focused the "?" and opened it;
                    // only a later tap closes it.
                    if (current === this && Date.now() - shownAt > 400) {
                        hideTip();
                    } else {
                        showTip(this);
                    }
                })
                .on('keydown', function (e) {
                    if ('Escape' === e.key) {
                        hideTip();
                    }
                });

            window.addEventListener('scroll', function () {
                if (current) {
                    placeTip(current);
                }
            }, { passive: true, capture: true });
            window.addEventListener('resize', hideTip);
        }

        // 10. Background jobs: "Run now" buttons.
        //
        //     A job that has more to do answers { more: true } and is called
        //     again straight away, so a long scan runs as a series of short
        //     requests with a progress bar rather than one request that hits
        //     PHP's time limit.
        var cfg = window.dangoUtilities || null;
        if (cfg) {
            $(document).on('click', '.dango-run-task', function () {
                var $btn = $(this);
                var $wrap = $btn.closest('.dango-task-run');
                var task = $wrap.data('task');
                var $status = $wrap.find('.dango-task-status');
                var $bar = $wrap.find('.dango-task-bar');
                var label = $btn.text();

                if ($btn.hasClass('is-busy')) {
                    return;
                }

                // Every button for this job, wherever it is on the page, shows
                // the same state while it runs.
                var $all = $('.dango-task-run[data-task="' + task + '"]');
                $all.find('.dango-run-task').addClass('is-busy').attr('aria-busy', 'true');
                $status.removeClass('is-good is-bad').text(cfg.i18n.running);

                var finish = function (ok, text) {
                    $all.find('.dango-run-task').removeClass('is-busy').removeAttr('aria-busy').text(label);
                    $status.addClass(ok ? 'is-good' : 'is-bad').text(text);
                    $bar.prop('hidden', true);
                };

                var step = function (n) {
                    $.post(cfg.ajaxUrl, { action: 'dango_utilities_run_task', nonce: cfg.taskNonce, task: task, step: n })
                        .done(function (res) {
                            if (!res || !res.success) {
                                finish(false, (res && res.data && res.data.message) || cfg.i18n.failed);
                                return;
                            }
                            var d = res.data;
                            if (d.more) {
                                $status.removeClass('is-good is-bad').text(d.progress || cfg.i18n.running);
                                if (null !== d.percent && undefined !== d.percent) {
                                    $bar.prop('hidden', false).find('span').css('width', d.percent + '%');
                                }
                                step(d.step);
                                return;
                            }
                            finish(true, d.summary);
                            if (d.last_run) {
                                var $row = $('[data-task-row="' + task + '"]');
                                $row.find('.dango-task-last-when').text(d.last_run);
                                $row.find('.dango-task-last-summary').text(d.summary);
                            }
                            $(document).trigger('dango:task-done', [task, d]);
                        })
                        .fail(function (xhr) {
                            var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                            finish(false, msg || cfg.i18n.failed);
                        });
                };

                step(0);
            });
        }

        // 11. Search report: check which "no results" terms find something now.
        //
        //     The Results column records what a visitor saw when they searched.
        //     If products were added since, that number is out of date, and the
        //     only way to tell was to open every term one at a time.
        var $recheck = $('#dango-search-recheck');
        if ($recheck.length && cfg) {
            $recheck.on('click', function () {
                var $btn = $(this);
                var $table = $($btn.data('table'));
                var terms = [];
                $table.find('tbody td.dango-term-cell').each(function () {
                    terms.push($(this).text().trim());
                });
                if (!terms.length) {
                    return;
                }

                $btn.prop('disabled', true);
                var $status = $('#dango-search-recheck-status').text(cfg.i18n.checking);

                $.post(cfg.ajaxUrl, { action: 'dango_utilities_search_recheck', nonce: cfg.searchNonce, terms: terms })
                    .done(function (res) {
                        $btn.prop('disabled', false);
                        if (!res || !res.success) {
                            $status.text((res && res.data && res.data.message) || cfg.i18n.failed);
                            return;
                        }
                        var counts = res.data.counts || {};
                        if (!$table.find('thead th.dango-recheck-head').length) {
                            $table.find('thead tr th').eq(2).after('<th class="dango-recheck-head">' + $('<span>').text(res.data.heading).html() + '</th>');
                        }
                        $table.find('tbody tr').each(function () {
                            var $tr = $(this);
                            var term = $tr.find('td.dango-term-cell').text().trim();
                            var n = counts.hasOwnProperty(term) ? counts[term] : null;
                            var $cell = $tr.find('td.dango-recheck-cell');
                            if (!$cell.length) {
                                $cell = $('<td class="dango-recheck-cell"></td>');
                                $tr.find('td').eq(2).after($cell);
                            }
                            $cell.removeClass('is-fixed is-still');
                            if (null === n) {
                                $cell.text('—');
                            } else if (n > 0) {
                                $cell.addClass('is-fixed').text(cfg.i18n.nowFinds.replace('%s', n));
                            } else {
                                $cell.addClass('is-still').text(cfg.i18n.stillNothing);
                            }
                        });
                        $status.text(res.data.summary || '');
                    })
                    .fail(function () {
                        $btn.prop('disabled', false);
                        $status.text(cfg.i18n.failed);
                    });
            });
        }

        // 12. Fade "saved" notices after 5 seconds. Errors and warnings stay
        // until dismissed: a failed import must not vanish before it is read.
        setTimeout(function () {
            $('.notice-success.is-dismissible').fadeOut('slow', function () {
                $(this).remove();
            });
        }, 5000);
    });
}(jQuery));
