$(function () {
    if (window.lucide) {
        window.lucide.createIcons();
    }

    $('#bdMenuToggle').on('click', function () {
        $('#bdMenu').toggleClass('open');
    });

    $('#bdMenuSearch').on('input', function () {
        var term = $.trim($(this).val()).toLowerCase();
        $('#bdMenu li[data-menu-label]').each(function () {
            var label = $(this).attr('data-menu-label');
            var childMatch = $(this).find('li[data-menu-label]').filter(function () {
                return $(this).attr('data-menu-label').indexOf(term) !== -1;
            }).length > 0;
            $(this).toggle(term === '' || label.indexOf(term) !== -1 || childMatch);
        });
        if (term !== '') {
            $('#bdMenu .collapse').addClass('show');
        } else {
            $('#bdMenu .collapse').removeClass('show');
        }
    });

    // Live overview on the Paid, Analytics & Tags page.
    function loadTile($tile, days) {
        var moduleKey = $tile.attr('data-module');
        var $body = $tile.find('.bd-tile-body');
        $body.removeClass('text-danger').addClass('text-muted small').text('Loading...');
        $tile.data('days', days);
        $.ajax({
            url: $('#bdLive').attr('data-url') + '/' + moduleKey,
            data: { days: days },
            dataType: 'json'
        }).done(function (res) {
            if ($tile.data('days') !== days) {
                return;
            }
            $body.empty().removeClass('text-muted small');
            $.each((res.data && res.data.tiles) || [], function (i, pair) {
                if ($body.hasClass('bd-kpi-grid')) {
                    $body.append($('<div class="bd-kpi"></div>')
                        .append($('<div class="bd-kpi-label"></div>').text(pair[0]))
                        .append($('<div class="bd-kpi-value"></div>').text(pair[1])));
                    return;
                }
                $body.append($('<div class="d-flex justify-content-between"></div>')
                    .append($('<span class="text-muted"></span>').text(pair[0]))
                    .append($('<strong></strong>').text(pair[1])));
            });
        }).fail(function (xhr) {
            if ($tile.data('days') !== days) {
                return;
            }
            var message = 'Could not load.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                message = xhr.responseJSON.message;
            }
            $body.removeClass('text-muted').addClass('text-danger small').text(message);
        });
    }

    function loadLive() {
        var days = $('#bdDays').val();
        $('.bd-tile').each(function () {
            loadTile($(this), days);
        });
    }

    $('.bd-check').on('click', function () {
        var $button = $(this);
        var $msg = $button.closest('.border').find('.bd-check-msg');
        $button.prop('disabled', true);
        $msg.removeClass('text-danger text-success').addClass('text-muted').text('Checking...');
        $.ajax({ url: $button.attr('data-url'), dataType: 'json' }).done(function (res) {
            $msg.removeClass('text-muted').addClass(res.success ? 'text-success' : 'text-danger').text(res.message);
        }).fail(function (xhr) {
            var message = 'Could not check.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                message = xhr.responseJSON.message;
            }
            $msg.removeClass('text-muted').addClass('text-danger').text(message);
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    $('.bd-copy').on('click', function () {
        var $button = $(this);
        var $box = $($button.attr('data-target'));
        $box.trigger('select');
        var done = function () {
            if (window.APP && APP.toast) {
                APP.toast('Copied', 'success');
            }
        };
        if (navigator.clipboard) {
            navigator.clipboard.writeText($box.val()).then(done);
        } else {
            document.execCommand('copy');
            done();
        }
    });

    // Full report: totals as number cards, day by day as bars, the rest as tables.
    function renderReport($section, res) {
        var key = $section.attr('data-report');
        var rows = (res.data && res.data.rows) || [];
        var columns = (res.data && res.data.columns) || [];
        var $msg = $section.find('.bd-report-msg');
        $msg.text('');
        if (key === 'totals') {
            var $cards = $section.find('.bd-report-cards').empty();
            $.each(rows, function (i, row) {
                $cards.append($('<div class="bd-kpi"></div>')
                    .append($('<div class="bd-kpi-label"></div>').text(row[0]))
                    .append($('<div class="bd-kpi-value"></div>').text(row[1])));
            });
        } else if (key === 'daily') {
            var $chart = $section.find('.bd-report-chart').empty();
            var ordered = rows.slice().reverse();
            var max = 0;
            $.each(ordered, function (i, row) {
                max = Math.max(max, parseFloat(String(row[1]).replace(/,/g, '')) || 0);
            });
            $section.find('.bd-chart-note').text(columns[1] ? 'Bars show ' + columns[1].toLowerCase() : '');
            $.each(ordered, function (i, row) {
                var value = parseFloat(String(row[1]).replace(/,/g, '')) || 0;
                var percent = max > 0 ? Math.max(2, Math.round(value / max * 100)) : 2;
                var tip = row[0] + ': ' + $.map(row.slice(1), function (cell, j) {
                    return columns[j + 1] + ' ' + cell;
                }).join(', ');
                var $bar = $('<div class="bd-bar"></div>').attr('title', tip);
                $bar.append($('<span class="bd-bar-fill"></span>').css('height', percent + '%'));
                $bar.append($('<small></small>').text(ordered.length <= 14 || i % 7 === 0 ? String(row[0]).slice(5) : ''));
                $chart.append($bar);
            });
        } else {
            var $head = $section.find('.bd-report-head').empty();
            var $body = $section.find('.bd-report-body').empty();
            $.each(columns, function (i, name) {
                $head.append($('<th></th>').text(name).toggleClass('text-end', i > 0));
            });
            $.each(rows, function (i, row) {
                var $tr = $('<tr></tr>');
                $.each(row, function (j, cell) {
                    $tr.append($('<td></td>').text(cell).toggleClass('text-end', j > 0));
                });
                $body.append($tr);
            });
        }
        if (!rows.length) {
            $msg.text('No data for this period.');
        }
    }

    function loadAllReports(scope) {
        $(scope + ' .bd-report').each(function () {
            var $section = $(this);
            var baseUrl = $section.closest('[data-url]').attr('data-url');
            var $msg = $section.find('.bd-report-msg').removeClass('text-danger').addClass('text-muted').text('Loading...');
            var days = $('#bdDays').val();
            $section.data('days', days);
            $.ajax({
                url: baseUrl + '/' + $section.attr('data-report'),
                data: { days: days },
                dataType: 'json'
            }).done(function (res) {
                if ($section.data('days') !== days) {
                    return;
                }
                renderReport($section, res);
            }).fail(function (xhr) {
                if ($section.data('days') !== days) {
                    return;
                }
                var message = 'Could not load.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                $msg.removeClass('text-muted').addClass('text-danger').text(message);
            });
        });
    }

    if ($('#bdLive').length) {
        $('#bdDays').on('change', function () {
            loadLive();
            if ($('#bdReportAll').length) {
                loadAllReports('#bdReportAll');
            }
            if (restLoaded) {
                loadAllReports('#bdReportRest');
            }
        });
        loadLive();
    }
    // The detailed report tables load when the Reports tab is first opened.
    var restLoaded = false;
    if ($('#bdReportAll').length) {
        loadAllReports('#bdReportAll');
    }
    $('.bd-tab[data-bs-target="#bd-pane-reports"]').on('shown.bs.tab', function () {
        if (!restLoaded) {
            restLoaded = true;
            loadAllReports('#bdReportRest');
        }
    });

    // Open the tab named in the address (#bd-pane-setup) and remember the tab clicked.
    if (window.location.hash && $('.bd-tab[data-bs-target="' + window.location.hash + '"]').length) {
        bootstrap.Tab.getOrCreateInstance($('.bd-tab[data-bs-target="' + window.location.hash + '"]')[0]).show();
    }
    $('.bd-tab').on('shown.bs.tab', function () {
        history.replaceState(null, '', $(this).attr('data-bs-target'));
    });
});

// Clients page: load each client's key numbers one after another.
$(function () {
    var $button = $('#bdLoadNumbers');
    if (!$button.length) {
        return;
    }
    $button.on('click', function () {
        var $cells = $('.bd-num-cell');
        var index = 0;
        $button.prop('disabled', true);
        function next() {
            if (index >= $cells.length) {
                $button.prop('disabled', false);
                return;
            }
            var $cell = $cells.eq(index++);
            $cell.text('Loading...');
            $.ajax({
                url: $button.attr('data-url') + '/' + encodeURIComponent($cell.attr('data-id')),
                data: { days: 7 },
                dataType: 'json'
            }).done(function (res) {
                $cell.empty();
                var rows = (res.data && res.data.rows) || [];
                if (!rows.length) {
                    $cell.text('Nothing connected');
                }
                $.each(rows, function (i, row) {
                    var text = row.text;
                    if ($.isArray(text)) {
                        text = $.map(text, function (pair) {
                            return pair[0] + ' ' + pair[1];
                        }).join(', ');
                    }
                    $cell.append($('<div></div>').append($('<strong></strong>').text(row.module + ': ')).append(document.createTextNode(text)));
                });
            }).fail(function () {
                $cell.text('Could not load.');
            }).always(next);
        }
        next();
    });
});

// A select with this class sends its form as soon as it changes.
$(function () {
    $('.bd-auto-submit').on('change', function () {
        this.form.submit();
    });
});
