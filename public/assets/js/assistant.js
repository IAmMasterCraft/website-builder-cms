// The assistant's conversation page: new lines appear while it works. Without
// this file the page works with its Refresh link. Text only via textContent.

const WHO = { person: 'You', agent: 'Assistant', note: 'Note' };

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
  text.textContent = m.text;
  li.append(text);
  return li;
}

export function initAssistant() {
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
