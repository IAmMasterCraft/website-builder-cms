// J1: the form editor. Without JavaScript every question has a place number
// and a "remove" tick, and three empty rows follow. Here questions are added,
// moved and removed in place, and only the boxes that matter are shown.

const CHOICES = ['select', 'radio', 'checks'];

document.querySelectorAll('[data-form-rows]').forEach((list) => {
  const panel = list.closest('section');
  const template = panel?.querySelector('[data-form-template]');
  const addWrap = panel?.querySelector('[data-form-add-wrap]');
  const add = panel?.querySelector('[data-form-add]');
  const status = panel?.querySelector('[data-form-status]');
  if (!template || !addWrap || !add) return;
  const max = Number(list.dataset.max || 40);
  const rows = () => [...list.querySelectorAll('[data-form-row]')];
  const say = (text) => { if (status) status.textContent = text; };
  let added = 0;

  const showFor = (row) => {
    const type = row.querySelector('[data-form-type]').value;
    row.querySelector('[data-form-options]').hidden = !CHOICES.includes(type);
    row.querySelector('[data-form-required]').hidden = type === 'info';
  };
  const renumber = () => {
    const all = rows();
    all.forEach((row, i) => {
      row.querySelector('[data-form-legend]').textContent = `Question ${i + 1}`;
      row.querySelector('[data-form-pos]').value = String(i + 1);
      row.querySelector('[data-form-up]').disabled = i === 0;
      row.querySelector('[data-form-down]').disabled = i === all.length - 1;
    });
    add.disabled = all.length >= max;
  };
  const setUp = (row) => {
    row.querySelector('[data-form-tools]').hidden = false;
    row.querySelectorAll('[data-form-plain]').forEach((el) => { el.hidden = true; });
    showFor(row);
    row.querySelector('[data-form-type]').addEventListener('change', () => showFor(row));
    const move = (step) => {
      const all = rows();
      const at = all.indexOf(row);
      const other = all[at + step];
      if (!other) return;
      if (step < 0) other.before(row); else other.after(row);
      renumber();
      const button = row.querySelector(step < 0 ? '[data-form-up]' : '[data-form-down]');
      (button.disabled ? row.querySelector(step < 0 ? '[data-form-down]' : '[data-form-up]') : button).focus();
      say(`Moved to place ${at + step + 1} of ${all.length}`);
    };
    row.querySelector('[data-form-up]').addEventListener('click', () => move(-1));
    row.querySelector('[data-form-down]').addEventListener('click', () => move(1));
    row.querySelector('[data-form-remove]').addEventListener('click', () => {
      const all = rows();
      const next = all[all.indexOf(row) + 1] ?? all[all.indexOf(row) - 1];
      row.remove();
      renumber();
      (next?.querySelector('input[type="text"]') ?? add).focus();
      say('Question removed. Save the form to keep this.');
    });
  };

  rows().forEach(setUp);
  renumber();
  addWrap.hidden = false;
  add.addEventListener('click', () => {
    added += 1;
    const holder = document.createElement('template');
    holder.innerHTML = template.innerHTML.replaceAll('new__N__', `new${Date.now()}${added}`);
    const row = holder.content.querySelector('[data-form-row]');
    list.append(row);
    setUp(row);
    renumber();
    row.querySelector('input[type="text"]').focus();
    say(`Question ${rows().length} added`);
  });
});
