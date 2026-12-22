const fieldIds = [
  'kiriof_destination_area_field',
  'kiriof_shipping_destination_area_field',
];

/**
 * Keep the District required marker in step with the chosen courier. PHP decides what is
 * validated, but WooCommerce does not re-render checkout fields when the courier changes.
 */
export function syncDistrictRequirement(form: HTMLFormElement, optionalText = '') {
  const chosen = Array.from(
    form.querySelectorAll<HTMLInputElement>('input[name^="shipping_method"]'),
  )
    .filter((input) => input.type === 'hidden' || input.checked)
    .map((input) => input.value);
  // Same rule as the server: only a complete choice of other couriers makes it optional.
  const required = !(
    chosen.length && chosen.every((rate) => rate && !/^kiriminaja-(official|instant)/.test(rate))
  );
  for (const id of fieldIds) {
    const row = form.querySelector<HTMLElement>(`#${id}`);
    const label = row?.querySelector('label');
    if (!row || !label || row.classList.contains('kiriof-classic-address-hidden')) continue;
    if (row.classList.contains('validate-required') !== required)
      row.classList.toggle('validate-required', required);
    const select = row.querySelector('select');
    if (select && select.getAttribute('aria-required') !== String(required))
      select.setAttribute('aria-required', String(required));
    const marker = label.querySelector('.required');
    const optional = label.querySelector('.optional');
    if (required) {
      optional?.remove();
      if (!marker) {
        const star = form.ownerDocument.createElement('abbr');
        star.className = 'required';
        star.textContent = '*';
        label.append(' ', star);
      }
    } else {
      marker?.remove();
      if (!optional && optionalText) {
        const note = form.ownerDocument.createElement('span');
        note.className = 'optional';
        note.textContent = `(${optionalText})`;
        label.append(' ', note);
      }
    }
  }
}
