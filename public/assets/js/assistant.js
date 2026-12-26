// The assistant's conversation page: new lines appear while it works. Without
// this file the page works with its Refresh link. Text only via textContent.

const WHO = { person: 'You', agent: 'Assistant', note: 'Note' };

// Addresses of admin screens become links, as in Admin\Assistant::linked().
function linked(el, text) {
  let at = 0;
  for (const m of text.matchAll(/(?<![\w/.:])\/admin(?:\/[a-z0-9-]+)+(?![\w/])/g)) {
    const a = document.createElement('a');
    a.href = m[0];
    a.textContent = m[0];
    el.append(text.slice(at, m.index), a);
    at = m.index + m[0].length;
  }
  el.append(text.slice(at));
}

function line(m) {
  const li = document.createElement('li');
  li.className = `assist-line is-${['person', 'agent', 'note', 'step'].includes(m.role) ? m.role : 'note'}`;
  if (WHO[m.role]) {
    const who = document.createElement('strong');
    who.className = 'assist-who';
    who.textContent = WHO[m.role];
    li.append(who);
  }
  const text = document.createElement('div');
  text.className = 'assist-text';
  if (m.role === 'agent') linked(text, m.text); else text.textContent = m.text;
  li.append(text);
  if (m.files?.length) {
    const files = document.createElement('ul');
    files.className = 'assist-files';
    files.setAttribute('aria-label', 'Attached files');
    m.files.forEach((name) => { const f = document.createElement('li'); f.textContent = name; files.append(f); });
    li.append(files);
  }
  return li;
}

// Too many or too large files are refused by the server too, but only after the upload.
function initFiles(input) {
  const problem = document.getElementById('as-files-problem');
  const check = () => {
    const files = [...input.files];
    const bytes = files.reduce((n, f) => n + f.size, 0);
    const most = Number(input.dataset.most);
    const room = Number(input.dataset.bytes);
    problem.textContent = files.length > most ? `Choose at most ${most} files.`
      : (room > 0 && bytes > room * 0.95 ? `Together these files are larger than this server accepts at once (${Math.floor(room / 1048576)} MB). Send fewer at a time.` : '');
    problem.hidden = problem.textContent === '';
    if (problem.hidden) input.removeAttribute('aria-invalid'); else input.setAttribute('aria-invalid', 'true');
    return problem.hidden;
  };
  input.addEventListener('change', check);
  input.form.addEventListener('submit', (e) => { if (!check()) { e.preventDefault(); input.focus(); } });
}

export function initAssistant() {
  document.querySelectorAll('[data-assist-files]').forEach(initFiles);
  const list = document.querySelector('[data-assist][data-busy="1"]');
  if (!list) return;
  const status = document.querySelector('[data-assist-status]');
  const slow = document.querySelector('[data-assist-slow]');
  let last = Number(list.dataset.last);
  let wait = 3000;

  const poll = async () => {
    if (!document.hidden) {
      try {
        const res = await fetch(`${list.dataset.src}?after=${last}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        if (res.status === 401 || res.status === 403 || res.status === 404 || res.redirected) { location.reload(); return; }
        const data = await res.json();
        data.messages.forEach((m) => { last = Math.max(last, m.id); list.append(line(m)); });
        if (data.status !== 'queued' && data.status !== 'working') { location.reload(); return; } // the answer form and the proposals
        if (status) status.textContent = data.stopping ? 'Stopping after this step.' : (data.status === 'queued' ? 'Waiting to start. This can take a minute.' : 'Working. You can leave this page; it goes on.');
        if (slow) slow.hidden = !data.slow;
        wait = 3000;
      } catch {
        wait = Math.min(wait * 2, 60000);
      }
    }
    setTimeout(poll, wait);
  };
  setTimeout(poll, 1500);
}
