import { describe, expect, test } from 'bun:test';
import { syncDistrictRequirement } from '../src/buyer/classic/district-requirement';
import { happy } from './helpers/ui-runtime';

describe('District required marker follows the chosen courier', () => {
	test('switches between required and optional as the courier changes', () => {
		const window = new happy.Window();
		const document = window.document;
		document.body.innerHTML = `<form class="checkout"><p id="kiriof_destination_area_field" class="validate-required"><label>District <abbr class="required">*</abbr></label><select></select></p><input type="radio" name="shipping_method[0]" value="flat_rate:1"><input type="radio" name="shipping_method[0]" value="kiriminaja-official_jne_REG"></form>`;
		const form = document.querySelector('form') as unknown as HTMLFormElement;
		const row = document.querySelector('p')!;
		const label = () => row.querySelector('label')!.textContent!.replace(/\s+/g, ' ').trim();
		const choose = (value: string) => {
			document.querySelectorAll('input').forEach((input: any) => {
				input.checked = input.value === value;
			});
			syncDistrictRequirement(form, 'optional');
			syncDistrictRequirement(form, 'optional');
		};

		choose('');
		expect(label()).toBe('District *');
		choose('flat_rate:1');
		expect(label()).toBe('District (optional)');
		expect(row.classList.contains('validate-required')).toBe(false);
		expect(row.querySelector('select')!.getAttribute('aria-required')).toBe('false');
		choose('kiriminaja-official_jne_REG');
		expect(label()).toBe('District *');
		expect(row.classList.contains('validate-required')).toBe(true);
		window.happyDOM.abort();
	});

	test('explains what District adds only while empty and another courier is listed', () => {
		const window = new happy.Window();
		const document = window.document;
		document.body.innerHTML = `<form class="checkout"><p id="kiriof_destination_area_field"><label>District</label><select><option value="">Choose</option><option value="7">Gambir</option></select></p><input type="radio" name="shipping_method[0]" value="flat_rate:1" checked></form>`;
		const form = document.querySelector('form') as unknown as HTMLFormElement;
		const select = document.querySelector('select') as any;
		const hints = () => {
			syncDistrictRequirement(form, '', 'More options');
			syncDistrictRequirement(form, '', 'More options');
			return Array.from(document.querySelectorAll('.kiriof-district-hint'), (node: any) => node.textContent);
		};

		expect(hints()).toEqual(['More options']);
		select.value = '7';
		expect(hints()).toEqual([]);
		select.value = '';
		(document.querySelector('input') as any).value = 'kiriminaja-official_jne_REG';
		expect(hints()).toEqual([]);
		window.happyDOM.abort();
	});
});
