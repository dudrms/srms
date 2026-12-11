/* 요청 등록 화면: Quill 에디터 초기화/동기화, 서비스×유형에 따른 프로세스 흐름 미리보기 */
(function () {
  var form = document.getElementById('request-form');
  var editorEl = document.getElementById('editor');
  var source = document.getElementById('content_html');
  var quill = null;

  if (editorEl && typeof Quill !== 'undefined') {
    quill = new Quill(editorEl, {
      theme: 'snow',
      modules: {
        toolbar: [
          [{ header: [1, 2, 3, false] }],
          ['bold', 'italic', 'underline', 'strike'],
          [{ list: 'ordered' }, { list: 'bullet' }],
          ['blockquote', 'code-block', 'link'],
          ['clean']
        ]
      }
    });
    if (source && source.value) {
      quill.clipboard.dangerouslyPasteHTML(source.value);
    }
  }

  if (form && source) {
    form.addEventListener('submit', function () {
      if (quill) {
        source.value = quill.getText().trim() === '' ? '' : quill.root.innerHTML;
      }
    });
  }

  /* 서비스를 고르면 유지보수 타입 선택지를 그 서비스에 연결된(제출 가능한) 타입으로 좁힌다. 제출 때 서버가 다시 검증한다. */
  (function () {
    var svc = document.getElementById('service_id');
    var typ = document.getElementById('maint_type');
    if (!form || !svc || !typ || !form.dataset.typeMap || svc.disabled || typ.disabled) { return; }
    var map;
    try { map = JSON.parse(form.dataset.typeMap); } catch (e) { return; }
    var selectText = typ.options.length ? typ.options[0].textContent : '';
    var all = Array.prototype.filter.call(typ.options, function (o) { return o.value !== ''; }).map(function (o) {
      return { value: o.value, text: o.textContent };
    });
    function apply() {
      var keep = typ.value;
      var allowed = svc.value === '' ? null : (map[svc.value] || []);
      while (typ.firstChild) { typ.removeChild(typ.firstChild); }
      var first = document.createElement('option');
      first.value = '';
      first.textContent = allowed === null ? form.dataset.msgPick : (allowed.length === 0 ? form.dataset.msgNone : selectText);
      typ.appendChild(first);
      (allowed || []).forEach(function (code) {
        all.forEach(function (o) {
          if (o.value === code) {
            var opt = document.createElement('option');
            opt.value = o.value;
            opt.textContent = o.text;
            if (o.value === keep) { opt.selected = true; }
            typ.appendChild(opt);
          }
        });
      });
      if (typ.value !== keep) { typ.dispatchEvent(new Event('change')); }
    }
    svc.addEventListener('change', apply);
    apply();
  })();

  var box = document.getElementById('flow-preview');
  var body = document.getElementById('flow-body');
  var service = document.getElementById('service_id');
  var type = document.getElementById('maint_type');
  if (!box || !body || !service || !type) {
    return;
  }

  function el(tag, text, cls) {
    var n = document.createElement(tag);
    if (text !== undefined) { n.textContent = text; }
    if (cls) { n.className = cls; }
    return n;
  }

  function render(res) {
    body.textContent = '';
    if (!res.ok) {
      body.appendChild(el('div', res.error, 'text-danger'));
      return;
    }
    body.appendChild(el('div', res.process + ' (v' + res.version + ')', 'fw-semibold mb-2 text-body'));
    var ol = el('ol', '', 'ps-3 mb-0 text-body');
    res.steps.forEach(function (s) {
      var li = document.createElement('li');
      li.appendChild(el('strong', s.name));
      li.appendChild(el('span', ' · ' + s.type + ' · ' + s.actor, 'text-muted'));
      ol.appendChild(li);
    });
    body.appendChild(ol);
  }

  function refresh() {
    if (!service.value || !type.value) {
      body.textContent = box.dataset.empty;
      return;
    }
    var q = new URLSearchParams({ service_id: service.value, maint_type: type.value });
    fetch(box.dataset.url + '?' + q.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(render)
      .catch(function () { body.textContent = box.dataset.empty; });
  }

  service.addEventListener('change', refresh);
  type.addEventListener('change', refresh);
  refresh();
})();
