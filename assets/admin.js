(function ($) {
    "use strict";

    $(function () {
        // 1. Initialize WordPress Color Picker
        if ($.isFunction($.fn.wpColorPicker)) {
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

            var matchCard = function ($card, q) {
                // A card matches on its own title and description as well as
                // on its fields, so searching for a module name finds it.
                return $card.text().toLowerCase().indexOf(q) !== -1;
            };

            $quickSearch.on('input', function () {
                var q = $(this).val().toLowerCase().trim();
                var $cards = $('.dango-setting-card, .dango-card');
                var shown = 0;

                if (!q) {
                    $cards.show();
                    $('.form-table tr, .dango-setting-subgroup, .dango-group-heading').show();
                    $empty.hide();
                    return;
                }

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
                            var hit = $(this).text().toLowerCase().indexOf(q) !== -1;
                            rowHit = rowHit || hit;
                            $(this).toggle(hit);
                        });
                        if (!rowHit) {
                            $card.find('.form-table tr').show();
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

                $empty
                    .text('Nothing on this tab matches \u201c' + $(this).val().trim() + '\u201d.')
                    .toggle(shown === 0);
            });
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

        // 9. Auto-dismiss dismissible notices after 5 seconds
        setTimeout(function () {
            $('.notice.is-dismissible').fadeOut('slow', function () {
                $(this).remove();
            });
        }, 5000);
    });
}(jQuery));
