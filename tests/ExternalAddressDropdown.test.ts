import { describe, expect, test } from 'bun:test';
import { syncDistrictAddress } from '../src/buyer/classic/district-address';
import { happy } from './helpers/ui-runtime';

function sync(cityControl: string) {
	const window = new happy.Window();
	const document = window.document;
	document.body.innerHTML = `<form><input name="billing_country" value="ID">${cityControl}<input name="billing_postcode" value=""><select name="kiriof_destination_area"><option value="7" selected>Gambir, Gambir, Jakarta Pusat, DKI Jakarta, 10110</option></select></form>`;
	const form = document.querySelector('form') as unknown as HTMLFormElement;
	syncDistrictAddress(form, {}, 'billing');
	const city = (form.querySelector('[name="billing_city"]') as HTMLInputElement).value;
	window.happyDOM.abort();
	return city;
}

describe('District sync next to external address dropdowns', () => {
	test("keeps another plugin's City value when its options do not match", () => {
		expect(
			sync('<select name="billing_city"><option value="IDNC1" selected>Depok</option></select>'),
		).toBe('IDNC1');
	});

	test('selects the matching option by its own value', () => {
		expect(
			sync(
				'<select name="billing_city"><option value="" selected></option><option value="IDNC2">Jakarta Pusat</option></select>',
			),
		).toBe('IDNC2');
	});

	test('still writes the name into a text City field', () => {
		expect(sync('<input name="billing_city" value="">')).toBe('Jakarta Pusat');
	});
});

describe('District sync next to an external location picker', () => {
	const composite = 'Depok, Depok, Pancoran Mas';

	function syncLocation(cityClass = '') {
		const window = new happy.Window();
		const document = window.document;
		document.body.innerHTML = `<form><input name="billing_country" value="ID"><p class="${cityClass}"><input name="billing_city" value="${composite}"></p><input name="billing_state" value="JB"><input name="billing_postcode" value="16431"><select name="kiriof_destination_area"><option value="7" selected>Gambir, Gambir, Jakarta Pusat, DKI Jakarta, 10110</option></select></form>`;
		const form = document.querySelector('form') as unknown as HTMLFormElement;
		syncDistrictAddress(form, { JK: 'DKI Jakarta' }, 'billing');
		const value = (name: string) =>
			(form.querySelector(`[name="billing_${name}"]`) as HTMLInputElement).value;
		const result = { city: value('city'), state: value('state'), postcode: value('postcode') };
		window.happyDOM.abort();
		return result;
	}

	test('keeps a composite City and its State while Postcode follows District', () => {
		expect(syncLocation()).toEqual({ city: composite, state: 'JB', postcode: '10110' });
	});

	test('still refreshes a City field hidden by the checkout layout', () => {
		expect(syncLocation('fkcf-hidden').city).toBe('Jakarta Pusat');
	});
});
