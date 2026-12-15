'use strict';
const leaveSubmitError = document.getElementById('leave-submit-error');
if (leaveSubmitError) {
  leaveSubmitError.focus({ preventScroll: true });
  leaveSubmitError.scrollIntoView({ block: 'center', behavior: 'instant' });
}

const leaveListViewport = window.matchMedia('(max-width: 700px)');
function setLeaveListDisclosure() {
  document.querySelectorAll('[data-mobile-filter]').forEach(panel => {
    panel.open = !leaveListViewport.matches || !!document.querySelector('.error');
  });
}
setLeaveListDisclosure();
leaveListViewport.addEventListener('change', setLeaveListDisclosure);

document.addEventListener('click', event => {
  const link = event.target.closest('a[data-preserve-list-scroll]');
  if (!link) return;
  const target = new URL(link.href, (parent.demoURL || parent.location.href));
  target.searchParams.set('return_scroll', String(Math.max(0, Math.round(window.scrollY))));
  link.href = target.href;
});
window.addEventListener('pageshow', event => {
  if (event.persisted) return;
  const query = new URLSearchParams(new URL(parent.demoURL || parent.location.href).search);
  const scroll = query.get('scroll');
  if (query.get('page') === 'admin-leaves' && /^\d{1,7}$/.test(scroll || '')) {
    window.scrollTo({ top: Number(scroll), behavior: 'instant' });
  }
});

const cardEntryViewport = window.matchMedia('(min-width: 701px)');
function expandDesktopCardEntry() {
  if (cardEntryViewport.matches) document.querySelectorAll('details.card-entry').forEach(panel => { panel.open = true; });
}
expandDesktopCardEntry();
cardEntryViewport.addEventListener('change', expandDesktopCardEntry);

document.querySelectorAll('[data-auth-notice]').forEach(notice => {
  window.setTimeout(() => notice.remove(), 3000);
});
function updateManualLeave(form) {
  const mode = form?.querySelector('select[name="leaveAccrual"]');
  const input = form?.querySelector('input[name="annualLeave"]');
  if (!mode || !input) return;
  const manual = mode.value === 'MANUAL';
  input.closest('label').hidden = !manual;
  input.disabled = !manual;
  input.required = manual;
}
document.querySelectorAll('select[name="leaveAccrual"]').forEach(select => updateManualLeave(select.form));
const leavePreviewRequests = new WeakMap();
function updateLeavePreview(form) {
  const preview = form?.querySelector('.leave-preview');
  if (!preview) return;
  const value = name => form.elements.namedItem(name)?.value;
  const type = value('leaveType');
  const endInput = form.elements.namedItem('endDate');
  const halfDay = ['AM_HALF', 'PM_HALF'].includes(type);
  endInput.readOnly = halfDay;
  if (halfDay) endInput.value = value('startDate');
  const startText = value('startDate'), endText = value('endDate');
  const key = [type, startText, endText].join('|');
  const previous = leavePreviewRequests.get(preview);
  if (previous?.key === key) return;
  clearTimeout(previous?.timer);
  previous?.controller.abort();
  const request = { key, controller: new AbortController() };
  leavePreviewRequests.set(preview, request);
  preview.classList.remove('is-warning');
  preview.removeAttribute('aria-busy');
  if (!startText || !endText || endText < startText || startText.slice(0, 4) !== endText.slice(0, 4)) {
    preview.textContent = '같은 연도 안에서 시작일과 종료일을 올바르게 선택해주세요.';
    return;
  }
  preview.textContent = '신청일 기준 연차를 계산하고 있습니다…';
  preview.setAttribute('aria-busy', 'true');
  request.timer = setTimeout(async () => {
    try {
      const url = new URL(preview.dataset.previewUrl, (parent.demoURL || parent.location.href));
      url.searchParams.set('leaveType', type);
      url.searchParams.set('startDate', startText);
      url.searchParams.set('endDate', endText);
      const response = await parent.localRequest(url, { credentials: 'same-origin', signal: request.controller.signal, cache: 'no-store' });
      if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Preview unavailable');
      const result = await response.json();
      if (leavePreviewRequests.get(preview) !== request || !preview.isConnected) return;
      if (!response.ok) {
        preview.textContent = result.error || '예상 일수를 확인하지 못했습니다. 날짜를 다시 선택해주세요.';
        preview.classList.add('is-warning');
        return;
      }
      const lines = [
        `이번 신청 ${result.days}일 · 연차 ${result.deduction}일 차감 예정`,
        `${result.startDate} 기준 신청 가능 ${result.available}일 · ${result.editing ? '변경' : '신청'} 후 추가 신청 가능 ${result.after}일`
      ];
      for (const period of result.periods || []) {
        lines.push(`${period.periodStart} ~ ${period.periodEnd}: 신청 가능 ${period.available}일 · 이번 차감 ${period.deduction}일 · 신청 후 ${period.after}일${period.shortage > 0 ? ` · ${period.shortage}일 부족` : ''}`);
      }
      if (result.shortage > 0) lines.push(`연차가 ${result.shortage}일 부족합니다. 날짜 또는 휴가 종류를 확인해주세요.`);
      else if (!result.deduction) lines.push('선택한 휴가는 연차를 차감하지 않습니다.');
      if (result.editing) lines.push('수정 중인 신청의 기존 차감·대기 일수를 제외한 예상입니다.');
      lines.push('시작일까지 발생할 연차를 반영한 예상이며, 최종 가능 여부는 저장 시 확인합니다.');
      preview.textContent = lines.join('\n');
      preview.classList.toggle('is-warning', result.shortage > 0);
    } catch (error) {
      if (error.name !== 'AbortError' && leavePreviewRequests.get(preview) === request && preview.isConnected) {
        preview.textContent = '예상 일수를 불러오지 못했습니다. 날짜를 다시 선택하거나 새로고침해주세요. 최종 가능 여부는 저장 시 확인합니다.';
        preview.classList.add('is-warning');
      }
    } finally {
      if (leavePreviewRequests.get(preview) === request) preview.removeAttribute('aria-busy');
    }
  }, 180);
}

document.querySelectorAll('.leave-preview').forEach(preview => updateLeavePreview(preview.closest('form')));
function updateLeaveDates(event) {
  const input = event.target;
  const form = input.form;
  if (input.name === 'startDate' && input.value && form?.querySelector('.leave-preview')) {
    form.elements.namedItem('endDate').value = input.value;
  }
  updateLeavePreview(form);
}
document.addEventListener('input', updateLeaveDates);
const sidebar = document.getElementById('sidebar');
const menuToggle = document.getElementById('menu-toggle');
if (sidebar && menuToggle) {
  const menuViewport = window.matchMedia('(max-width: 900px)');
  const closeButton = document.getElementById('menu-close');
  const backdrop = document.getElementById('menu-backdrop');
  const main = document.querySelector('.shell > main');
  function syncMenu() {
    const open = menuViewport.matches && sidebar.classList.contains('open');
    const hidden = menuViewport.matches && !open;
    if (main) main.inert = open;
    if (hidden && sidebar.contains(document.activeElement)) menuToggle.focus();
    sidebar.inert = hidden;
    if (backdrop) backdrop.hidden = !open;
    document.body.classList.toggle('mobile-menu-open', open);
    menuToggle.setAttribute('aria-expanded', String(open));
    menuToggle.setAttribute('aria-label', open ? '메뉴 닫기' : '메뉴 열기');
  }
  function closeMenu() {
    sidebar.classList.remove('open');
    syncMenu();
    if (menuViewport.matches) menuToggle.focus();
  }
  menuToggle.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    syncMenu();
    if (sidebar.classList.contains('open')) closeButton?.focus();
  });
  closeButton?.addEventListener('click', closeMenu);
  backdrop?.addEventListener('click', closeMenu);
  sidebar.addEventListener('click', event => {
    if (menuViewport.matches && event.target.closest('a[href]')) closeMenu();
  });
  document.addEventListener('keydown', event => {
    if (!menuViewport.matches || !sidebar.classList.contains('open')) return;
    if (event.key === 'Escape') { event.preventDefault(); closeMenu(); return; }
    if (event.key !== 'Tab') return;
    const items = [...sidebar.querySelectorAll('button, a[href], summary')].filter(el => !el.disabled && el.getClientRects().length);
    const first = items[0], last = items[items.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
  });
  menuViewport.addEventListener('change', () => {
    closeMenu();
    if (!menuViewport.matches && (document.activeElement === menuToggle || document.activeElement === closeButton)) sidebar.querySelector('a')?.focus();
  });
  syncMenu();
}
function updateResignationDate(form) {
  const status = form?.querySelector('select[name="isActive"]');
  const input = form?.querySelector('input[name="resignationDate"]');
  if (!status || !input) return;
  const resigned = status.value === '0';
  input.closest('label').hidden = !resigned;
  input.disabled = !resigned;
  input.required = resigned;
}
document.querySelectorAll('select[name="isActive"]').forEach(select => updateResignationDate(select.form));
document.addEventListener('submit', event => {
  const form = event.target;
  if (form.matches('form[data-confirm]') && !confirm(form.dataset.confirm)) event.preventDefault();
});
document.addEventListener('change', event => {
  if (event.target.matches('select[name="leaveAccrual"]')) updateManualLeave(event.target.form);
  if (event.target.matches('select[name="isActive"]')) updateResignationDate(event.target.form);
  updateLeaveDates(event);
  if (event.target.matches('input[name="receipt"]') && event.target.files.length) {
    const flag = event.target.form?.querySelector('select[name="hasReceipt"]');
    if (flag) flag.value = '1';
  }
});

let phpDialogLoading = false;
document.addEventListener('click', async event => {
  const link = event.target.closest('a[data-dialog]');
  if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
  event.preventDefault();
  if (phpDialogLoading || document.querySelector('dialog.php-dialog[open]')) return;
  phpDialogLoading = true;
  try {
    const response = await parent.localRequest(link.href, {credentials: 'same-origin'});
    if (!response.ok) throw new Error('Page unavailable');
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const selector = link.dataset.dialog === 'balance' ? '.balance-adjustment-panel' : link.dataset.dialog === 'summary' ? '.employee-layout > section:last-child' : link.dataset.dialog === 'edit' ? '.employee-layout > section:first-child' : '.content .formpanel';
    const panel = page.querySelector(selector);
    if (!panel) throw new Error('Session or page changed');
    const dialog = document.createElement('dialog');
    dialog.className = 'php-dialog ' + (link.dataset.dialog === 'summary' ? 'summary-dialog' : '');
    const heading = document.createElement('div'); heading.className = 'dialog-heading';
    const title = document.createElement('h2');
    title.textContent = link.dataset.dialog === 'summary' ? '직원 연차 상세' : page.querySelector('.title h1')?.textContent || '정보 수정';
    const employee = page.querySelector('.employee-identity');
    if (employee) title.textContent = `${employee.dataset.employeeName}(${employee.dataset.loginId})`;
    title.id = 'php-dialog-title';
    dialog.setAttribute('aria-labelledby', title.id);
    const close = document.createElement('button');close.type = 'button';close.className = 'link';close.textContent = '닫기';close.addEventListener('click', () => dialog.close());
    heading.append(title, close);dialog.append(heading, panel);
    panel.querySelectorAll('form').forEach(form => form.setAttribute('action', link.href));
    document.body.append(dialog);
    dialog.addEventListener('close', () => {dialog.remove();link.focus();}, {once:true});
    dialog.querySelectorAll('select[name="leaveAccrual"]').forEach(select => updateManualLeave(select.form));
    dialog.querySelectorAll('select[name="isActive"]').forEach(select => updateResignationDate(select.form));
    dialog.showModal();
    dialog.querySelectorAll('.leave-preview').forEach(preview => updateLeavePreview(preview.closest('form')));
  } catch {
    parent.navigate(link.href);
  } finally {
    phpDialogLoading = false;
  }
});


const loginForm = document.querySelector('form.login-form');
if (loginForm) {
  // Portfolio-only sample credentials. Only the selected role goes to PHP-WASM.
  const role = loginForm.elements.email;
  const submit = loginForm.querySelector('button[type=submit]');
  const fields = document.createElement('div');
  fields.style.cssText = 'display:grid;gap:14px';
  fields.innerHTML = `
    <label>아이디<input type="text" autocomplete="off" placeholder="아이디를 입력해 주세요" required></label>
    <label>비밀번호<input type="password" autocomplete="off" placeholder="비밀번호를 입력해 주세요" required></label>
    <div style="display:flex;gap:8px;align-items:center">
      <div data-role-slot style="flex:1;min-width:0"></div>
      <button type="button" style="width:auto;white-space:nowrap;background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;padding:12px">데모 계정 넣기</button>
    </div>`;
  const [userId, pass] = fields.querySelectorAll('input');
  const roleLabel = role.closest('label');
  roleLabel.replaceWith(fields);
  role.setAttribute('aria-label', '데모 역할');
  fields.querySelector('[data-role-slot]').append(role);
  submit.textContent = '로그인';
  const hint = loginForm.querySelector('small');
  hint.textContent = '데모 전용입니다. 실제 계정 정보는 입력하지 마세요. ' + hint.textContent;
  submit.after(hint);
  const samplePassword = 'demo1234!';
  const fillDemo = () => {
    userId.value = 'demo-' + role.value;
    pass.value = samplePassword;
    loginForm.querySelector('#login-error')?.remove();
    submit.focus();
  };
  fields.querySelector('button').addEventListener('click', fillDemo);
  role.addEventListener('change', () => {
    if (userId.value || pass.value) fillDemo();
  });
  let submitting = false;
  loginForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (submitting) return;
    submitting = true;
    const button = loginForm.querySelector('button[type=submit]');
    button.disabled = true;
    loginForm.setAttribute('aria-busy', 'true');
    const showError = message => {
      let error = loginForm.querySelector('#login-error');
      if (!error) {
        error = document.createElement('p');
        error.id = 'login-error';
        error.className = 'login-error';
        error.setAttribute('role', 'alert');
        button.before(error);
      }
      error.textContent = message;
      userId.setAttribute('aria-describedby', error.id);
    };
    try {

      const account = Array.from(role.options).find(option => userId.value.trim() === 'demo-' + option.value);
      if (!account || pass.value !== samplePassword) {
        showError('데모 계정 정보가 맞지 않습니다. 데모 계정 넣기를 눌러 주세요.');
        return;
      }
      role.value = account.value;
      await parent.runtimeReady;
      const response = await parent.localRequest(loginForm.getAttribute('action') || (parent.demoURL || parent.location.href), {
        method: 'POST', body: new FormData(loginForm), credentials: 'same-origin',
        headers: {'X-Requested-With': 'JUHEE-Login', Accept: 'application/json'}
      });
      const result = await response.json();
      if (!response.ok) {
        if (typeof result.csrf === 'string') loginForm.querySelector('[name="csrf"]').value = result.csrf;
        showError(result.error || '로그인에 실패했습니다. 다시 시도해주세요.');
      } else {
        if (typeof result.redirect !== 'string') throw new Error('Missing redirect');
        const destination = new URL(result.redirect, (parent.demoURL || parent.location.href));
        if (destination.origin !== parent.location.origin) throw new Error('Invalid redirect');
        parent.navigate(destination.href);
        return;
      }
    } catch {
      showError('로그인 결과를 확인하지 못했습니다. 다시 시도해주세요.');
    } finally {
      submitting = false;
      button.disabled = false;
      loginForm.removeAttribute('aria-busy');
    }
  });
}
