/* 자원관리 화면: 형태/위치에 따른 입력 항목 표시, N:M 선택 추가, 행 추가, 무기한 체크. */
(function () {
  'use strict';

  /* data-show: physical | virtual | cloud | onprem_physical | onprem_virtual */
  function currentTokens() {
    var form = document.querySelector('select[name="form_cd"]');
    var loc = document.querySelector('select[name="location_cd"]');
    if (!form || !loc) { return null; }
    var f = form.value, l = loc.value;
    var t = {};
    t.physical = f === 'PHYSICAL';
    t.virtual = f === 'VIRTUAL';
    t.cloud = l === 'CLOUD';
    t.onprem_physical = l === 'ONPREM' && f === 'PHYSICAL';
    t.onprem_virtual = l === 'ONPREM' && f === 'VIRTUAL';
    return t;
  }

  function applyShow() {
    var t = currentTokens();
    if (!t) { return; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-show]'), function (el) {
      var on = !!t[el.getAttribute('data-show')];
      el.hidden = !on;
      Array.prototype.forEach.call(el.querySelectorAll('input,select,textarea'), function (i) { i.disabled = !on; });
    });
    applyPerpetual();
    Array.prototype.forEach.call(document.querySelectorAll('fieldset.asset-sec'), function (fs) {
      var kids = fs.querySelectorAll('.row > *');
      fs.hidden = kids.length > 0 && !Array.prototype.some.call(kids, function (k) { return !k.hidden; });
    });
  }

  /* 무기한 체크: 연결된 종료일 입력을 비활성화한다. data-perp-for="입력 name" */
  function applyPerpetual() {
    Array.prototype.forEach.call(document.querySelectorAll('input[data-perp-for]'), function (cb) {
      var target = document.querySelector('[name="' + cb.getAttribute('data-perp-for') + '"]');
      if (target) { target.disabled = cb.checked; }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    ['form_cd', 'location_cd'].forEach(function (n) {
      var s = document.querySelector('select[name="' + n + '"]');
      if (s) { s.addEventListener('change', applyShow); }
    });
    applyShow();
    Array.prototype.forEach.call(document.querySelectorAll('input[data-perp-for]'), function (cb) {
      cb.addEventListener('change', applyPerpetual);
    });
    applyPerpetual();

    /* N:M 선택 추가: 검색 가능한 select 에서 고르고 추가하면 표에 행이 생긴다(이름[id][필드]). */
    Array.prototype.forEach.call(document.querySelectorAll('[data-pick]'), function (box) {
      var sel = box.querySelector('[data-pick-sel]');
      var body = box.querySelector('[data-pick-rows]');
      var tpl = box.querySelector('[data-pick-tpl]');
      var add = box.querySelector('[data-pick-add]');
      add.addEventListener('click', function () {
        var id = sel.value;
        if (!/^\d+$/.test(id) || body.querySelector('tr[data-id="' + id + '"]')) { return; }
        var label = sel.options[sel.selectedIndex].textContent;
        var wrap = document.createElement('tbody');
        wrap.innerHTML = tpl.innerHTML.replace(/__ID__/g, id);
        var tr = wrap.firstElementChild;
        tr.querySelector('[data-pick-label]').textContent = label;
        body.appendChild(tr);
        sel.value = '';
      });
      box.addEventListener('click', function (ev) {
        var del = ev.target.closest('[data-pick-del]');
        if (del) { del.closest('tr').remove(); }
      });
    });

    /* 행 추가형 입력 */
    Array.prototype.forEach.call(document.querySelectorAll('[data-rows]'), function (box) {
      var body = box.querySelector('[data-rows-body]');
      var tpl = box.querySelector('[data-rows-tpl]');
      var next = body.children.length;
      box.querySelector('[data-rows-add]').addEventListener('click', function () {
        var wrap = document.createElement('tbody');
        wrap.innerHTML = tpl.innerHTML.replace(/__I__/g, String(next++));
        body.appendChild(wrap.firstElementChild);
      });
      box.addEventListener('click', function (ev) {
        var del = ev.target.closest('[data-rows-del]');
        if (del) { del.closest('tr').remove(); }
      });
    });
  });
})();
