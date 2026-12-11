// H6: "Add a line" on the expense claim form. Without JavaScript the form
// shows spare empty lines and the claimant saves to get more; the server
// reads only description, cost and quantity and computes every total.

function renumber(li, index) {
  const n = index + 1;
  li.querySelectorAll('input').forEach((input) => {
    input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
    input.id = input.id.replace(/exp-l\d+-/, `exp-l${n}-`);
    input.value = '';
    input.removeAttribute('aria-invalid');
  });
  li.querySelectorAll('label').forEach((label) => {
    label.htmlFor = label.htmlFor.replace(/exp-l\d+-/, `exp-l${n}-`);
    label.textContent = label.textContent.replace(/^Line \d+:/, `Line ${n}:`);
  });
}

document.querySelectorAll('[data-expense-lines]').forEach((list) => {
  const button = list.closest('fieldset')?.querySelector('[data-add-line]');
  if (!button) return;
  const max = Number(list.dataset.max || 30);
  const update = () => { button.hidden = list.children.length >= max; };
  button.addEventListener('click', () => {
    const last = list.lastElementChild;
    if (!last || list.children.length >= max) return;
    const li = last.cloneNode(true);
    renumber(li, list.children.length);
    list.append(li);
    update();
    li.querySelector('input')?.focus();
  });
  update();
});
