<?php
/**
 * 단계 입력 폼(추가/수정 공용). 입력을 4구역(기본/처리자/진행 규칙/첨부·메일)으로 나누고,
 * 선택에 따라 필요한 칸만 활성화한다(process.js 의 data-step-form).
 * @var array|null $s 수정 대상 단계(null 이면 추가)
 * @var array<string,string> $tr 단계명 번역 ja/en
 * @var string $action
 * @var list<array> $roles
 * @var list<array> $users
 * @var list<array> $steps 이 버전의 단계(반려 이동 대상 목록용)
 * @var list<string> $templates 선택 가능한 메일 템플릿 코드
 */

use App\Services\ProcessService;

$val = static fn(string $k, string $d = ''): string => $s !== null && $s[$k] !== null ? (string)$s[$k] : $d;
$curActor = $val('actor_type', 'ROLE');
$curVal = $val('actor_value');
$roleActor = in_array($curActor, ['ROLE', 'REQUESTER_DEPT_ROLE'], true);
$curType = $val('step_type', 'REVIEW');
$fid = 'sf' . ($s['step_id'] ?? 'new');
$ownNo = $s !== null ? (int)$s['step_no'] : count($steps) + 1;
$allowReject = $val('allow_reject', '1') === '1';
$attachMode = $val('attach_mode', 'NONE');
$notify = $val('notify_tmpl');
$tmpls = $templates;
if ($notify !== '' && !in_array($notify, $tmpls, true)) {
    $tmpls[] = $notify;
}
$hasTr = false;
foreach (\App\Services\Translations::LANGS as $l) {
    $hasTr = $hasTr || ($tr[$l] ?? '') !== '';
}
?>
<form method="post" action="<?= e(url($action)) ?>" class="row g-3" data-step-form>
  <?= csrf_field() ?>

  <div class="col-12">
    <div class="fw-semibold small text-muted mb-2">1. <?= e(t('process.sec_basic')) ?></div>
    <div class="row g-2">
      <div class="col-md-5"><label class="form-label required" for="<?= e($fid) ?>_nm"><?= e(t('process.step_name')) ?></label>
        <input class="form-control form-control-sm" id="<?= e($fid) ?>_nm" name="step_nm" value="<?= e($val('step_nm')) ?>" maxlength="100" required></div>
      <div class="col-md-4"><label class="form-label" for="<?= e($fid) ?>_type"><?= e(t('process.step_type')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_type" name="step_type" data-hint-target="<?= e($fid) ?>_type_hint">
          <?php foreach (ProcessService::STEP_TYPES as $x): ?>
            <option value="<?= e($x) ?>" data-hint="<?= e(t('ptype_hint.' . $x)) ?>"<?= $curType === $x ? ' selected' : '' ?>><?= e(t('ptype.' . $x)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-md-12 form-text mt-1" id="<?= e($fid) ?>_type_hint"><?= e(t('ptype_hint.' . $curType)) ?></div>
      <div class="col-12">
        <details<?= $hasTr ? ' open' : '' ?>>
          <summary class="small text-muted"><?= e(t('process.other_langs')) ?></summary>
          <div class="row g-2 mt-1">
            <?php foreach (\App\Services\Translations::LANGS as $l): ?>
              <div class="col-md-3"><label class="form-label small mb-1"><?= e(lang_name($l)) ?></label>
                <input class="form-control form-control-sm" name="name_<?= e($l) ?>" value="<?= e($tr[$l] ?? '') ?>" maxlength="100"></div>
            <?php endforeach; ?>
          </div>
        </details>
      </div>
    </div>
  </div>

  <div class="col-12 border-top pt-2">
    <div class="fw-semibold small text-muted mb-2">2. <?= e(t('process.sec_actor')) ?></div>
    <div class="row g-2">
      <div class="col-md-4"><label class="form-label" for="<?= e($fid) ?>_actor"><?= e(t('process.actor_type')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_actor" name="actor_type" data-hint-target="<?= e($fid) ?>_actor_hint">
          <?php foreach (ProcessService::ACTOR_TYPES as $x): ?>
            <option value="<?= e($x) ?>" data-hint="<?= e(t('actor_hint.' . $x)) ?>"<?= $curActor === $x ? ' selected' : '' ?>><?= e(t('actor.' . $x)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php // 롤/사용자 칸은 해당 유형일 때만 의미가 있다. 다른 유형이면 "선택"으로 비우고 비활성화해 이전 값이 남아 보이지 않게 한다. ?>
      <div class="col-md-3"><label class="form-label" for="<?= e($fid) ?>_role"><?= e(t('process.actor_role')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_role" name="actor_role"<?= $roleActor ? '' : ' disabled' ?>>
          <option value=""><?= e(t('common.select')) ?></option>
          <?php foreach ($roles as $r): ?>
            <option value="<?= e($r['role_cd']) ?>"<?= $roleActor && $curVal === $r['role_cd'] ? ' selected' : '' ?>><?= e(master_name('ROLE', (string)$r['role_cd'], (string)$r['role_nm'])) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-md-3"><label class="form-label"><?= e(t('process.actor_user')) ?></label>
        <select class="form-select form-select-sm" name="actor_user"<?= $curActor === 'USER' ? '' : ' disabled' ?> data-filter data-filter-short="<?= e(t('common.search')) ?>" data-filter-ph="<?= e(t('common.filter_ph')) ?>" data-filter-empty="<?= e(t('common.empty')) ?>">
          <option value=""><?= e(t('common.select')) ?></option>
          <?= user_options($users, $curActor === 'USER' && ctype_digit((string)$curVal) ? (int)$curVal : null) ?>
        </select></div>
      <div class="col-md-2"><label class="form-label" for="<?= e($fid) ?>_mode"><?= e(t('process.approval_mode')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_mode" name="approval_mode">
          <?php foreach (ProcessService::APPROVAL_MODES as $x): ?>
            <option value="<?= e($x) ?>"<?= $val('approval_mode', 'ANY') === $x ? ' selected' : '' ?>><?= e(t('amode.' . $x)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-12 form-text mt-1" id="<?= e($fid) ?>_actor_hint"><?= e(t('actor_hint.' . $curActor)) ?></div>
    </div>
  </div>

  <div class="col-12 border-top pt-2">
    <div class="fw-semibold small text-muted mb-2">3. <?= e(t('process.sec_rule')) ?></div>
    <div class="row g-2 align-items-start">
      <div class="col-md-3"><label class="form-label" for="<?= e($fid) ?>_due"><?= e(t('process.due_days')) ?></label>
        <input class="form-control form-control-sm" id="<?= e($fid) ?>_due" type="number" min="1" max="365" name="due_days" value="<?= e($val('due_days')) ?>">
        <div class="form-text"><?= e(t('process.due_hint')) ?></div></div>
      <div class="col-md-3"><label class="form-label d-block">&nbsp;</label>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="allow_reject" value="1" id="<?= e($fid) ?>_ar" data-reject-toggle="<?= e($fid) ?>_rt"<?= $allowReject ? ' checked' : '' ?>>
          <label class="form-check-label" for="<?= e($fid) ?>_ar"><?= e(t('process.allow_reject')) ?></label>
        </div></div>
      <div class="col-md-6"><label class="form-label" for="<?= e($fid) ?>_rt"><?= e(t('process.reject_to')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_rt" name="reject_to_step"<?= $allowReject ? '' : ' disabled' ?>>
          <option value=""><?= e(t('process.reject_to_ph')) ?></option>
          <?php foreach ($steps as $x): if ((int)$x['step_no'] >= $ownNo) { continue; } ?>
            <option value="<?= (int)$x['step_no'] ?>"<?= $val('reject_to_step') === (string)$x['step_no'] ? ' selected' : '' ?>><?= (int)$x['step_no'] ?>. <?= e(master_name('STEP', (string)$x['step_id'], (string)$x['step_nm'])) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(t('process.reject_hint')) ?></div></div>
    </div>
  </div>

  <div class="col-12 border-top pt-2">
    <div class="fw-semibold small text-muted mb-2">4. <?= e(t('process.sec_attach')) ?></div>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label" for="<?= e($fid) ?>_am"><?= e(t('process.attach_mode')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_am" name="attach_mode" data-attach-toggle="<?= e($fid) ?>_lim">
          <?php foreach (ProcessService::ATTACH_MODES as $x): ?>
            <option value="<?= e($x) ?>"<?= $attachMode === $x ? ' selected' : '' ?>><?= e(t('attach.' . $x)) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(t('process.attach_hint')) ?></div></div>
      <div class="col-md-9<?= $attachMode === 'NONE' ? ' d-none' : '' ?>" id="<?= e($fid) ?>_lim">
        <div class="row g-2">
          <div class="col-md-3"><label class="form-label"><?= e(t('process.attach_max_cnt')) ?></label>
            <input class="form-control form-control-sm" type="number" min="1" max="50" name="attach_max_cnt" value="<?= e($val('attach_max_cnt')) ?>"<?= $attachMode === 'NONE' ? ' disabled' : '' ?>></div>
          <div class="col-md-3"><label class="form-label"><?= e(t('process.attach_max_mb')) ?></label>
            <input class="form-control form-control-sm" type="number" min="1" max="200" name="attach_max_mb" value="<?= e($val('attach_max_mb')) ?>"<?= $attachMode === 'NONE' ? ' disabled' : '' ?>></div>
          <div class="col-md-6"><label class="form-label"><?= e(t('process.attach_exts')) ?></label>
            <input class="form-control form-control-sm" name="attach_exts" value="<?= e($val('attach_exts')) ?>" placeholder="pdf,xlsx,png"<?= $attachMode === 'NONE' ? ' disabled' : '' ?>></div>
          <div class="col-12 form-text mt-0"><?= e(t('process.attach_exts_hint')) ?></div>
        </div>
      </div>
      <div class="col-md-5"><label class="form-label" for="<?= e($fid) ?>_nt"><?= e(t('process.notify_tmpl')) ?></label>
        <select class="form-select form-select-sm" id="<?= e($fid) ?>_nt" name="notify_tmpl">
          <option value=""><?= e(t('process.notify_default', ['code' => \App\Services\MailTemplates::FALLBACK])) ?></option>
          <?php foreach ($tmpls as $c): ?><option value="<?= e($c) ?>"<?= $notify === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(t('process.notify_hint')) ?></div></div>
    </div>
  </div>

  <div class="col-12">
    <button class="btn btn-sm btn-primary"><?= e(t($s === null ? 'common.add' : 'common.save')) ?></button>
  </div>
</form>
