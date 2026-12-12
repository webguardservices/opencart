(function ($) {
 'use strict';
 $(function () {
  var $root = $('#filter-report');
  if (!$root.length) return;
  var token = encodeURIComponent($root.attr('data-token'));
  var base = 'index.php?route=report/report&code=report_builder&user_token=' + token;
  var endpoint = 'index.php?route=extension/report/report_builder/';
  var savedId = Number($root.attr('data-saved-id')) || 0;
  var timer, request, generation = 0;
  var $results = $('#rb-results');
  $results.on('change', '.rb-page-size', function () { $root.find('[name=filter_page_size]').val(this.value); refresh(); });
  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  function query() {
   return $root.find('[name^="filter_"]').map(function () {
    var value = $.trim($(this).val());
    return encodeURIComponent(this.name) + '=' + encodeURIComponent(value);
   }).get().join('&');
  }
  function sync() {
   [['field', 'fields'], ['total', 'totals']].forEach(function (item) {
    var values = $root.find('.rb-' + item[0] + ':checked').map(function () { return this.value; }).get();
    $root.find('[name="filter_' + item[1] + '"]').val(values.length ? values.join(',') : '-');
   });
  }
  function pending() {
   if ($results.attr('aria-busy') !== 'true') $results.css('min-height', $results.outerHeight() + 'px');
   generation++;
   if (request) { request.abort(); request = null; }
   $results.attr('aria-busy', 'true').empty().append($('<p role="status">').text('Loading report...'));
  }
  function refresh() {
   clearTimeout(timer);
   sync();
   pending();
   var current = generation;
   var filters = query();
   request = $.ajax({url: endpoint + 'results&user_token=' + token + '&' + filters + (savedId ? '&saved=' + savedId : ''), timeout: 30000})
    .done(function (html) {
     if (current !== generation) return;
     var $html = $('<div>').append($.parseHTML(html, document, false));
     if (!$html.find('table.table').length) {
      $results.empty().append($('<p role="alert" class="alert alert-danger">').text('Report unavailable. Reload the page and sign in again if needed.'));
      return;
     }
     $results.html($html.contents());
     if (!reducedMotion.matches && $results[0].animate) $results[0].animate([{opacity: .35}, {opacity: 1}], {duration: 120, easing: 'ease-out'});
     $root.find('[name="filter_order"]').val($results.find('thead .rb-sort').map(function () { return $(this).attr('data-key'); }).get().join(','));
     var $sorted = $results.find('th[aria-sort!="none"] .rb-sort').first();
     $root.find('[name="filter_sort"]').val($sorted.attr('data-key') || '');
     $root.find('[name="filter_dir"]').val($sorted.closest('th').attr('aria-sort') === 'descending' ? 'desc' : 'asc');
     history.replaceState(null, '', base + '&' + query() + (savedId ? '&saved=' + savedId : ''));
    }).fail(function (xhr, status) {
     if (current !== generation || status === 'abort') return;
     var $error = $('<div>').append($.parseHTML(xhr.responseText || '', document, false)).find('.rb-error').first();
     $results.empty().append($('<p role="alert" class="alert alert-danger">').text($error.length ? $error.text() : 'Could not load the report. Check your connection, then change a filter to retry or reload the page.'));
    }).always(function () {
     if (current === generation) $results.attr('aria-busy', 'false').css('min-height', '');
    });
  }
  function later() { clearTimeout(timer); pending(); timer = setTimeout(refresh, 350); }
  function mutate(action, values, onError) {
   var $buttons = $root.find('.rb-saved button');
   $buttons.prop('disabled', true);
   return $.ajax({url: endpoint + action + '&user_token=' + token, type: 'POST', data: values, dataType: 'json', timeout: 30000})
    .fail(function (xhr) { var message = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'The saved report could not be changed. Please try again.'; if (onError) onError(message); else alert(message); })
    .always(function () { $buttons.prop('disabled', false); });
  }
  var $saveModal = $('#modal-rb-save');
  var $name = $('#rb-favorite-name');
  var saving = false;
  function saveError(message) {
   $('#rb-save-error').text(message).prop('hidden', false);
   $('#rb-name-field').addClass('has-error');
   $name.attr('aria-invalid', 'true').trigger('focus');
  }
  function save(id) {
   if (!id) {
    $('#rb-save-error').text('').prop('hidden', true);
    $('#rb-name-field').removeClass('has-error');
    $name.removeAttr('aria-invalid').val($('#rb-template').val() ? $('#rb-template option:selected').text() : '');
    $saveModal.modal('show');
    return;
   }
   sync();
   mutate('save', {id: id, name: $('#rb-saved option:selected').text(), config: query()}).done(function (json) {
    if (json.error) { alert(json.error); return; }
    location.href = base + '&saved=' + encodeURIComponent(json.id);
   });
  }
  $('#modal-rb-save, #modal-rb-options').on('show.bs.modal', function () { $(this).toggleClass('fade', !reducedMotion.matches); });
  $saveModal.on('shown.bs.modal', function () { $name.trigger('focus').trigger('select'); });
  $saveModal.on('hide.bs.modal', function (event) { if (saving) event.preventDefault(); });
  $saveModal.on('hidden.bs.modal', function () { $('#rb-save').trigger('focus'); });
  $name.on('input', function () {
   $('#rb-save-error').text('').prop('hidden', true);
   $('#rb-name-field').removeClass('has-error');
   $name.removeAttr('aria-invalid');
  });
  $('#rb-save-form').on('submit', function (event) {
   event.preventDefault();
   if (saving) return;
   var name = $.trim($name.val());
   if (!name) { saveError($saveModal.attr('data-required')); return; }
   sync();
   saving = true;
   $saveModal.attr('aria-busy', 'true').find('input, button').prop('disabled', true);
   var $submit = $('#rb-save-submit');
   $submit.text($submit.attr('data-saving'));
   mutate('save', {id: 0, name: name, config: query()}, saveError).done(function (json) {
    if (!json || json.error || !/^[1-9][0-9]*$/.test(String(json.id))) {
     saveError(json && json.error ? json.error : $saveModal.attr('data-failed'));
     return;
    }
    location.href = base + '&saved=' + encodeURIComponent(json.id);
   }).always(function () {
    saving = false;
    $saveModal.attr('aria-busy', 'false').find('input, button').prop('disabled', false);
    $submit.text($submit.attr('data-label'));
    if (!$('#rb-save-error').prop('hidden')) $name.trigger('focus');
   });
  });
  $root.on('change', '.rb-field, .rb-total', function () {
   var $input = $(this);
   var group = $input.hasClass('rb-field') ? '.rb-field' : '.rb-total';
   var message = '';
   if ($root.find(group + ':checked').length > 12) {
    $input.prop('checked', false).closest('label').removeClass('active');
    message = 'Choose up to 12 row fields and 12 totals. Remove a selection before adding another.';
   } else if (!$root.find('.rb-field:checked, .rb-total:checked').length) {
    $input.prop('checked', true).closest('label').addClass('active');
    message = 'Keep at least one row field or total selected.';
   }
   $root.find('.rb-notice').text(message);
   if (!message) { showOptions(); refresh(); }
  });
  $root.on('change', 'select[name^="filter_"]', function () {
   if (this.name === 'filter_focus') $root.find('.rb-threshold').toggleClass('hidden', this.value !== 'low_stock');
   if (this.name === 'filter_range') $root.find('.rb-custom').toggleClass('hidden', this.value !== 'custom');
   refresh();
  });
  $root.on('input', '[name="filter_search"]', later);
  $root.on('input change', '.rb-date, [name="filter_threshold"]', later);
  $root.find('.date').on('dp.change', later).datetimepicker({pickTime: false});
  $('#rb-template').on('change', function () { location.href = base + (this.value ? '&template=' + encodeURIComponent(this.value) : ''); });
  $root.on('click', '[data-favorite]', function () { location.href = base + '&saved=' + encodeURIComponent($(this).attr('data-favorite')); });
  $results.on('click', '.rb-move', function () {
   var keys = $results.find('thead .rb-sort').map(function () { return $(this).attr('data-key'); }).get();
   var from = keys.indexOf($(this).attr('data-key'));
   var to = from + Number($(this).attr('data-step'));
   if (from < 0 || to < 0 || to >= keys.length) return;
   var key = keys.splice(from, 1)[0];
   keys.splice(to, 0, key);
   $root.find('[name="filter_order"]').val(keys.join(','));
   refresh();
  });
  $root.on('click', '[data-source]', function () { location.href = base + '&filter_source=' + encodeURIComponent($(this).attr('data-source')); });
  $results.on('click', '.rb-sort', function () {
   var key = $(this).attr('data-key');
   var same = $root.find('[name="filter_sort"]').val() === key;
   var direction = same ? ($root.find('[name="filter_dir"]').val() === 'asc' ? 'desc' : 'asc') : ($(this).attr('data-numeric') === '1' ? 'desc' : 'asc');
   $root.find('[name="filter_sort"]').val(key);
   $root.find('[name="filter_dir"]').val(direction);
   refresh();
  });
  var optionFields = JSON.parse($root.attr('data-option-fields'));
  var optionTotals = JSON.parse($root.attr('data-option-totals'));
  var $options = $('#modal-rb-options'), optionsSaving = false;
  function showOptions() {
   [['.rb-field', optionFields], ['.rb-total', optionTotals]].forEach(function (group) {
    $root.find(group[0]).each(function () { $(this).closest('label').toggleClass('rb-option-hidden', !this.checked && group[1].indexOf(this.value) < 0); });
   });
  }
  function syncBulkOptions() {
   var $choices = $options.find('.tab-pane.active .rb-setting-field, .tab-pane.active .rb-setting-total');
   var total = $choices.length, selected = $choices.filter(':checked').length;
   $('#rb-options-select-all').prop('checked', total > 0 && selected === total).prop('indeterminate', selected > 0 && selected < total).prop('disabled', optionsSaving || !$choices.filter('[data-in-use="0"]').length);
   $options.find('.rb-visible-count').text(selected + ' of ' + total + ' options visible');
  }
  function optionBusy(busy) {
   optionsSaving = busy;
   $options.attr('aria-busy', busy ? 'true' : 'false').find('button').prop('disabled', busy);
   $options.find('input').each(function () { $(this).prop('disabled', busy || $(this).attr('data-in-use') === '1'); });
   syncBulkOptions();
  }
  $('#rb-options').on('click', function () {
   $('#rb-options-error').text('').prop('hidden', true);
   $options.find('.rb-settings-source').each(function () {
    var $pane = $(this), current = $pane.attr('data-source') === $root.find('[name=filter_source]').val();
    [['.rb-setting-field', '.rb-field', 'data-fields'], ['.rb-setting-total', '.rb-total', 'data-totals']].forEach(function (group) {
     var selected = current ? $root.find(group[1] + ':checked').map(function () { return this.value; }).get() : [];
     var choices = JSON.parse($pane.attr(group[2]));
     $pane.find(group[0]).each(function () {
      var used = selected.indexOf(this.value) >= 0;
      $(this).attr('data-in-use', used ? '1' : '0').prop('checked', used || choices.indexOf(this.value) >= 0).prop('disabled', used);
      $(this).closest('label').toggleClass('rb-setting-locked', used).find('.rb-in-use').prop('hidden', !used);
     });
    });
   });
   $options.find('.rb-settings-tabs a[href="#rb-settings-' + $root.find('[name=filter_source]').val() + '"]').tab('show');
   syncBulkOptions();
   $options.modal('show');
  });
  $options.on('shown.bs.modal', function () { $options.find('.tab-pane.active input:not(:disabled)').first().trigger('focus'); });
  $options.on('hide.bs.modal', function (event) { if (optionsSaving) event.preventDefault(); });
  $options.on('hidden.bs.modal', function () { $('#rb-options').trigger('focus'); });
  $options.on('shown.bs.tab', '.rb-settings-tabs a', function () { $options.find('.rb-settings-tabs a').attr('aria-selected', 'false').attr('tabindex', '-1'); $(this).attr('aria-selected', 'true').attr('tabindex', '0'); syncBulkOptions(); });
  $options.on('keydown', '.rb-settings-tabs a', function (event) {
   if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(event.key) < 0) return;
   event.preventDefault(); var $tabs = $options.find('.rb-settings-tabs a'), index = $tabs.index(this);
   index = event.key === 'Home' ? 0 : event.key === 'End' ? $tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + $tabs.length) % $tabs.length;
   $tabs.eq(index).tab('show').trigger('focus');
  });
  $('#rb-options-select-all').on('change', function () { var checked = this.checked; $options.find('.tab-pane.active .rb-setting-field, .tab-pane.active .rb-setting-total').filter('[data-in-use="0"]').prop('checked', checked); syncBulkOptions(); });
  $options.on('change', '.rb-setting-field,.rb-setting-total', syncBulkOptions);
  $('#rb-options-form').on('submit', function (event) {
   event.preventDefault();
   if (optionsSaving) return;
   var sets = {};
   $options.find('.rb-settings-source').each(function () {
    var $pane = $(this);
    sets[$pane.attr('data-source')] = {fields: $pane.find('.rb-setting-field:checked').map(function () { return this.value; }).get(), totals: $pane.find('.rb-setting-total:checked').map(function () { return this.value; }).get()};
   });
   optionBusy(true);
   $.ajax({url: endpoint + 'optionSets&user_token=' + token, type: 'POST', dataType: 'json', timeout: 10000, data: {data: JSON.stringify(sets)}})
    .done(function (result) {
     if (!result.ok) { optionError(); return; }
     $options.find('.rb-settings-source').each(function () { var $pane = $(this), prefs = result.preferences[$pane.attr('data-source')]; $pane.attr('data-fields', JSON.stringify(prefs.fields)).attr('data-totals', JSON.stringify(prefs.totals)); });
     var current = result.preferences[$root.find('[name=filter_source]').val()];
     optionFields = current.fields; optionTotals = current.totals;
     showOptions(); optionsSaving = false; $options.modal('hide');
    }).fail(optionError).always(function () { optionBusy(false); });
   function optionError() { $('#rb-options-error').text($options.attr('data-error')).prop('hidden', false); }
  });
  $('#rb-saved').on('change', function () { location.href = base + (this.value ? '&saved=' + encodeURIComponent(this.value) : ''); });
  $('#rb-save').on('click', function () { save(0); });
  $('#rb-update').on('click', function () { save(savedId); });
  $('#rb-delete').on('click', function () {
   if (confirm($root.attr('data-confirm-delete'))) mutate('delete', {id: savedId}).done(function (json) {
    if (json.error) { alert(json.error); return; }
    location.href = base;
   });
  });
 });
})(jQuery);
