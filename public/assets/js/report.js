// 리포트 차트: canvas[data-chart] 의 JSON 명세로 Chart.js 를 그린다(인라인 스크립트 금지 정책).
(function () {
  'use strict';
  if (typeof Chart === 'undefined') { return; }
  var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
  Chart.defaults.color = dark ? '#c9d1d9' : '#334155';
  Chart.defaults.borderColor = dark ? 'rgba(240,246,252,0.12)' : 'rgba(15,23,42,0.1)';
  // 파랑 중심 팔레트(어두운 테마는 같은 계열의 밝은 톤)
  var palette = dark
    ? ['#58a6ff', '#56d364', '#e3b341', '#ff7b72', '#bc8cff', '#39c5cf', '#ffa657', '#79c0ff', '#8b949e', '#f778ba']
    : ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#0d9488', '#ea580c', '#0891b2', '#64748b', '#db2777'];
  document.querySelectorAll('canvas[data-chart]').forEach(function (cv) {
    var spec;
    try { spec = JSON.parse(cv.getAttribute('data-chart')); } catch (e) { return; }
    var pie = spec.type === 'doughnut';
    var datasets = spec.datasets.map(function (d, i) {
      var ds = { label: d.label, data: d.data };
      if (pie) {
        ds.backgroundColor = spec.labels.map(function (_, k) { return palette[k % palette.length]; });
      } else {
        ds.backgroundColor = palette[i % palette.length];
        ds.borderColor = palette[i % palette.length];
      }
      return ds;
    });
    var options = { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { position: 'bottom' } } };
    if (!pie) {
      var ints = spec.datasets.every(function (d) { return d.data.every(Number.isInteger); });
      options.scales = {
        x: { stacked: !!spec.stacked },
        y: { stacked: !!spec.stacked, beginAtZero: true, ticks: ints ? { precision: 0 } : {} }
      };
    }
    new Chart(cv, { type: spec.type, data: { labels: spec.labels, datasets: datasets }, options: options });
  });
})();
