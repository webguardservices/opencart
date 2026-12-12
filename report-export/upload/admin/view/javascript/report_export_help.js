(function ($) {
 'use strict';
 $(function () {
  var $active = null, $bubble = null, sequence = 0, hideTimer = null;
  var hints = false, $hintToggle = $('#re-hints-enabled'), hintKey = 'webguard:hints:' + ($hintToggle.attr('data-scope') || 'local');
  try { hints = localStorage.getItem(hintKey) === '1'; } catch (error) {}
  $hintToggle.prop('checked', hints).on('change', function () { hints = this.checked; close(); try { localStorage.setItem(hintKey,hints?'1':'0'); } catch (error) {} });
  $('.re-tip-source').each(function () {
   var marker = this, $marker = $(marker), $label = $marker.closest('label[for]'), $targets;
   if ($label.length) {
    $targets = $label.add(document.getElementById($label.attr('for')));
   } else if ($marker.closest('.checkbox').length) {
    $targets = $marker.closest('.checkbox').find('input,label');
   } else if ($marker.prev().is('button,select,input')) {
    $targets = $marker.prev();
   } else {
    var $heading = $marker.closest('.rb-label');
    $targets = $heading.add($heading.next('.rb-pills').find('input,label'));
   }
   $targets.attr('data-re-tip', $marker.attr('data-re-help'));
   $marker.remove();
  });
  function close() {
   clearTimeout(hideTimer);
   if ($active) {
    var original = $active.data('re-original-description');
    if (original) $active.attr('aria-describedby', original); else $active.removeAttr('aria-describedby');
   }
   if ($bubble) $bubble.remove();
   $active = $bubble = null;
  }
  function place() {
   if (!$active || !$bubble) return;
   var rect = $active[0].getBoundingClientRect(), width = $bubble.outerWidth(), height = $bubble.outerHeight();
   var left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
   var top = rect.bottom + 8;
   if (top + height > window.innerHeight - 12) top = Math.max(12, rect.top - height - 8);
   $bubble.css({left:left, top:top});
  }
  function open(control) {
   if (!hints) return;
   clearTimeout(hideTimer);
   if ($active && $active[0] === control) { place(); return; }
   close(); $active = $(control);
   var id = 're-help-' + (++sequence);
   $bubble = $('<div>', {id:id, role:'tooltip', 'class':'re-help-popup'}).text($active.attr('data-re-tip')).appendTo(document.body);
   var original = $active.attr('aria-describedby') || '';
   $active.data('re-original-description', original).attr('aria-describedby', (original + ' ' + id).trim()); place();
  }
  function delayedClose() {
   hideTimer = setTimeout(function () {
    if ($active && document.activeElement !== $active[0] && !$active.is(':hover') && (!$bubble || !$bubble.is(':hover'))) close();
   }, 140);
  }
  $(document).on('mouseenter focusin', '[data-re-tip]', function (event) {
   if (event.type === 'focusin' && event.target !== this) return;
   open(this);
  });
  $(document).on('mouseleave', '[data-re-tip],.re-help-popup', delayedClose);
  $(document).on('mouseenter', '.re-help-popup', function () { clearTimeout(hideTimer); });
  $(document).on('focusout', '[data-re-tip]', close);
  $(document).on('click', function (event) { if (!$(event.target).closest('[data-re-tip],.re-help-popup').length) close(); });
  $(document).on('hide.bs.modal', close);
  $(window).on('resize', place);
  document.addEventListener('scroll', place, true);
  document.addEventListener('keydown', function (event) {
   if (event.key === 'Escape' && $bubble) { close(); event.preventDefault(); event.stopImmediatePropagation(); }
  }, true);
 });
})(jQuery);
