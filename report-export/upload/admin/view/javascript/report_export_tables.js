(function ($) {
	if (window.reportExportTables) {
		return;
	}

	window.reportExportTables = true;

	var config = $.extend({lists: true, reports: true, hidden: [], maxRows: 20000, maxPages: 500}, window.reportExportConfig || {});
	var MAX_ROWS = Math.max(100, Math.min(200000, parseInt(config.maxRows, 10) || 20000));
	var MAX_PAGES = Math.max(1, Math.min(5000, parseInt(config.maxPages, 10) || 500));
	var MAX_CELLS = 250000;
	var MAX_TEXT = 8 * 1024 * 1024;
	var exporting = false;
	var PAGES_RE = /\((\d+)\s+[^)\d]+\)/;

	function clean(text) {
		return $.trim(String(text).replace(/[\s\u00A0]+/g, ' '));
	}

	function rowCells(tr) {
		var cells = [];

		$(tr).children('td, th').each(function () {
			var span = parseInt($(this).attr('colspan'), 10) || 1;

			cells.push(clean($(this).text()));

			for (var i = 1; i < span; i++) {
				cells.push('');
			}
		});

		return cells;
	}

	function readTable($table) {
		var head = [];
		var rows = [];

		$table.children('thead').children('tr').each(function () {
			head.push(rowCells(this));
		});

		$table.children('tbody').children('tr').add($table.children('tr')).each(function () {
			var $cells = $(this).children('td, th');

			if (!$cells.length) {
				return;
			}

			if (!head.length && !$(this).children('td').length) {
				head.push(rowCells(this));

				return;
			}

			// the "no results" row is one cell across the table
			if ($cells.length == 1 && (parseInt($cells.eq(0).attr('colspan'), 10) || 1) > 1) {
				return;
			}

			rows.push(rowCells(this));
		});

		return {head: head, rows: rows};
	}

	function signature(data) {
		return JSON.stringify(data.head);
	}

	// drops columns that are empty in every row (checkboxes, edit buttons, images)
	function trim(head, rows) {
		var cols = 0;

		$.each(head.concat(rows), function (i, row) {
			cols = Math.max(cols, row.length);
		});

		var keep = [];

		for (var c = 0; c < cols; c++) {
			var isAction = false;

			$.each(head, function (i, row) {
				if (row[c] && /^actions?$/i.test(clean(row[c]))) {
					isAction = true;

					return false;
				}
			});

			if (isAction) {
				continue;
			}

			for (var r = 0; r < rows.length; r++) {
				if (rows[r][c]) {
					keep.push(c);

					break;
				}
			}
		}

		function pick(row) {
			var out = [];

			for (var i = 0; i < keep.length; i++) {
				out.push(row[keep[i]] === undefined ? '' : row[keep[i]]);
			}

			return out;
		}

		var outHead = [];
		var outRows = [];

		for (var h = 0; h < head.length; h++) {
			outHead.push(pick(head[h]));
		}

		for (var n = 0; n < rows.length; n++) {
			outRows.push(pick(rows[n]));
		}

		return {head: outHead, rows: outRows};
	}

	function pageInfo($table) {
		var $box = $table.closest('.panel-body');

		if (!$box.length) {
			$box = $table.closest('#content');
		}

		var pages = 1;
		var template = '';
		var ok = false;

		$box.find('.text-right').each(function () {
			var match = $(this).text().match(PAGES_RE);

			if (match) {
				pages = parseInt(match[1], 10);
				ok = true;
			}
		});

		$box.find('ul.pagination a[href]').each(function () {
			var href = $(this).attr('href');

			if (/[?&]page=\d+/.test(href)) {
				template = href.replace(/([?&])page=\d+/, '$1page={n}');

				return false;
			}
		});

		var forceFetch = false;
		var batchPages = Number($table.attr('data-rb-export-pages'));
		if (pages > 1 && template && Number.isInteger(batchPages) && batchPages > 0) {
			pages = batchPages; forceFetch = true; template += '&export_batch=1';
		}
		return {pages: pages, template: template, ok: ok, forceFetch: forceFetch};
	}

	function tokenParameter() {
		var match = location.search.match(/[?&](user_token|token)=([^&]+)/);

		return match ? match[1] + '=' + match[2] : '';
	}

	function send(format, name, data) {
		var auth = tokenParameter();
		var action = 'index.php?route=extension/module/report_export/table' + (auth ? '&' + auth : '');
		var $form = $('<form method="post" style="display:none"></form>').attr('action', action);

		$('<input type="hidden" name="format">').val(format).appendTo($form);
		$('<input type="hidden" name="name">').val(name).appendTo($form);
		var payload = JSON.stringify(data);
		if (new Blob([payload]).size > MAX_TEXT) {
			throw new Error('Export is too large. Narrow the filters or reduce the row limit.');
		}
		$('<input type="hidden" name="data">').val(payload).appendTo($form);

		$form.appendTo('body').submit();

		setTimeout(function () {
			$form.remove();
		}, 2000);
	}

	function fileName() {
		var match = location.search.match(/[?&]route=([^&]+)/);
		var code = location.search.match(/[?&]code=([^&]+)/);
		var name = match ? decodeURIComponent(match[1]) : 'table';

		if (name == 'report/report' && code) {
			name = decodeURIComponent(code[1]);
		}

		return name.replace(/[^a-z0-9]+/gi, '_');
	}

	function fetchPage(url, sig) {
		var target = document.createElement('a');
		target.href = url;
		if (target.host !== location.host || target.protocol !== location.protocol) {
			return $.Deferred().reject().promise();
		}
		return $.ajax({url: target.href, dataType: 'html', cache: false, timeout: 30000}).then(function (html) {
			var matches = [];
			$('<div>').append($.parseHTML(html, document, false)).find('table').each(function () {
				var data = readTable($(this));
				if (data.rows.length && signature(data) === sig) {
					matches.push(data);
				}
			});
			// Login pages, changed layouts and ambiguous grids are never empty success.
			return matches.length === 1 ? matches[0].rows : $.Deferred().reject().promise();
		});
	}

	function run(format, $table, $button) {
		if (exporting) {
			return;
		}
		var $buttons = $button.closest('.btn-group').find('button');
		var $label = $button.find('.ret-label');
		var original = $label.text();
		var data = readTable($table);
		var info = pageInfo($table);
		var total = Math.min(info.pages, MAX_PAGES);
		var rows = [];
		var cells = 0;
		$.each(data.head, function (i, row) { cells += row.length; });
		var text = JSON.stringify(data.head).length;
		var next = 1;
		var sig = signature(data);
		exporting = true;
		$buttons.prop('disabled', true);

		function release() {
			exporting = false;
			$buttons.prop('disabled', false);
			$label.text(original);
		}
		function stop(message) {
			release();
			alert(message);
		}
		function finish(limited) {
			if (limited && !confirm('Export limit reached. Download only the first ' + rows.length + ' rows collected? Narrow the filters for a complete export.')) {
				release();
				return;
			}
			try {
				send(format, fileName(), trim(data.head, rows));
				release();
			} catch (error) {
				stop(error.message);
			}
		}
		function append(pageRows) {
			for (var i = 0; i < pageRows.length && rows.length < MAX_ROWS; i++) {
				cells += pageRows[i].length;
				text += JSON.stringify(pageRows[i]).length;
				if (cells > MAX_CELLS || text > MAX_TEXT) {
					stop('Export is too large. Narrow the filters or reduce the row limit.');
					return false;
				}
				rows.push(pageRows[i]);
			}
			return true;
		}
		if ((info.pages > 1 || info.forceFetch) && !info.template) {
			stop('Export stopped: pagination links are unavailable. Reload the page and try again.');
			return;
		}
		if (info.pages <= 1 && !info.forceFetch) {
			if (append(data.rows)) {
				finish(data.rows.length > MAX_ROWS);
			}
			return;
		}
		function step() {
			var n = next++;
			$label.text('Exporting ' + n + ' / ' + total);
			fetchPage(info.template.replace('{n}', n), sig).done(function (pageRows) {
				var clipped = pageRows.length > MAX_ROWS - rows.length;
				if (!append(pageRows)) {
					return;
				}
				if (rows.length >= MAX_ROWS || n >= total) {
					finish(n < info.pages || clipped);
				} else {
					step();
				}
			}).fail(function () {
				stop('Export stopped: page ' + n + ' could not be loaded or its table changed. Your session may have expired. Reload and try again.');
			});
		}
		step();
	}

	function hiddenHere() {
		var match = location.search.match(/[?&]route=([^&]+)/);
		var route = match ? decodeURIComponent(match[1]) : '';

		return $.inArray(route, config.hidden) !== -1;
	}

	function isReportPage() {
		var match = location.search.match(/[?&]route=([^&]+)/);

		return match && decodeURIComponent(match[1]) == 'report/report';
	}

	function attach($table) {
		if ($table.data('ret') || $table.closest('.modal').length || !$table.children('thead').length) {
			return;
		}

		$table.data('ret', true);

		if (hiddenHere() || !(isReportPage() ? config.reports : config.lists)) {
			return;
		}

		if (!pageInfo($table).ok || !readTable($table).rows.length) {
			return;
		}

		var $holder = $table.closest('.table-responsive');

		if (!$holder.length) {
			$holder = $table;
		}

		var $box = $('<div class="clearfix" style="margin-bottom:8px;"><div class="btn-group pull-right"><button type="button" class="btn btn-default btn-sm ret-excel" title="Download Excel with column widths and preserved identifiers"><i class="fa fa-file-excel-o"></i> <span class="ret-label">Export Excel</span></button><button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" title="Other export formats" aria-label="Other export formats" aria-haspopup="true"><span class="caret"></span></button><ul class="dropdown-menu dropdown-menu-right"><li><a href="#" data-format="xlsx"><i class="fa fa-file-excel-o"></i> Excel (.xlsx) - recommended</a></li><li><a href="#" data-format="csv" title="Plain data; Excel controls column widths and automatic conversions"><i class="fa fa-file-text-o"></i> CSV (.csv) - raw data</a></li></ul></div></div>');

		$box.find('button.ret-excel').on('click', function () {
			run('xlsx', $table, $(this));
		});

		$box.find('a[data-format]').on('click', function (e) {
			e.preventDefault();

			run($(this).data('format'), $table, $box.find('button.ret-excel'));
		});

		$holder.before($box);
	}

	function scan() {
		$('#content table.table').each(function () {
			attach($(this));
		});
	}

	$(function () {
		scan();

		$(document).ajaxComplete(function () {
			setTimeout(scan, 50);
		});
	});
})(jQuery);
