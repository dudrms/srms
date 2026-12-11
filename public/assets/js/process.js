/* 프로세스 단계 드래그 정렬: 서버에 새 순서를 저장하고 새로고침한다. */
(function () {
  var list = document.getElementById('step-list');
  if (!list || !list.dataset.orderUrl || typeof Sortable === 'undefined') {
    return;
  }
  Sortable.create(list, {
    handle: '.drag-handle',
    animation: 150,
    onEnd: function () {
      var ids = Array.prototype.map.call(list.querySelectorAll(':scope > li'), function (li) {
        return li.dataset.id;
      }).join(',');
      var body = new URLSearchParams();
      body.set('ids', ids);
      fetch(list.dataset.orderUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': list.dataset.csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { window.alert(res.error || 'error'); }
        window.location.reload();
      }).catch(function () { window.location.reload(); });
    }
  });
})();

/* 처리자/참조자 폼: 유형을 바꾸면 해당 유형에 쓰이지 않는 롤/사용자/부서 칸을 "선택"으로 비우고 비활성화한다(이전에 고른 값이 남아 보이는 혼동 방지). */
(function () {
  var forms = {
    actor_type: [['actor_role', ['ROLE', 'REQUESTER_DEPT_ROLE']], ['actor_user', ['USER']]],
    cc_type: [['cc_role', ['ROLE']], ['cc_user', ['USER']], ['cc_dept', ['DEPT']]]
  };
  document.addEventListener('change', function (ev) {
    var type = ev.target;
    if (!type || !type.form || !forms[type.name]) { return; }
    forms[type.name].forEach(function (pair) {
      var sel = type.form.elements[pair[0]];
      if (!sel) { return; }
      var on = pair[1].indexOf(type.value) !== -1;
      if (!on) { sel.value = ''; }
      sel.disabled = !on;
      var box = sel.parentNode.querySelector('.filter-input');
      if (box) { box.disabled = !on; if (!on) { box.value = ''; } }
    });
  });
})();

/* 단계 폼: 선택한 유형의 설명을 보여 주고, 반려 허용 해제 시 반려 이동 단계를, 첨부 "불가" 시 첨부 한도 칸을 비활성화한다. */
(function () {
  function byId(id) { return document.getElementById(id); }
  function hint(sel) {
    var out = byId(sel.dataset.hintTarget);
    var opt = sel.options[sel.selectedIndex];
    if (out && opt) { out.textContent = opt.dataset.hint || ''; }
  }
  document.addEventListener('change', function (ev) {
    var el = ev.target;
    if (!el || !el.form || !el.form.hasAttribute('data-step-form')) { return; }
    if (el.dataset.hintTarget) { hint(el); }
    if (el.dataset.rejectToggle) {
      var rt = byId(el.dataset.rejectToggle);
      if (rt) { rt.disabled = !el.checked; if (!el.checked) { rt.value = ''; } }
    }
    if (el.dataset.attachToggle) {
      var box = byId(el.dataset.attachToggle);
      var none = el.value === 'NONE';
      if (box) {
        box.classList.toggle('d-none', none);
        Array.prototype.forEach.call(box.querySelectorAll('input'), function (i) { i.disabled = none; });
      }
    }
  });
})();
