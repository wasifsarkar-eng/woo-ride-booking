const initCoveragePicker = () => {
	const picker = document.querySelector('[data-coverage-picker]');
	if (!picker || !window.wrbCoverage) return;
	const state = picker.querySelector('[data-coverage-state]');
	const county = picker.querySelector('[data-coverage-county]');
	const selected = picker.querySelector('[data-coverage-selected]');
	const populate = () => {
		county.replaceChildren(new Option(window.wrbCoverage.allState, state.value));
		(window.wrbCoverage.counties[state.value] || []).forEach(name => county.add(new Option(name, `${state.value}|${name}`)));
	};
	const add = (value, label) => {
		const existing = Array.from(selected.querySelectorAll('input')).find(input => input.value === value);
		if (existing) { existing.checked = true; return; }
		const row = document.createElement('p');
		const text = document.createElement('label');
		const input = document.createElement('input');
		input.type = 'checkbox';
		input.name = picker.dataset.fieldName;
		input.value = value;
		input.checked = true;
		text.append(input, ` ${label}`);
		row.append(text);
		selected.append(row);
	};
	state.addEventListener('change', populate);
	picker.querySelector('[data-coverage-add]').addEventListener('click', () => {
		add(county.value, `${state.options[state.selectedIndex].text}: ${county.options[county.selectedIndex].text}`);
	});
	picker.querySelector('[data-coverage-nyc]').addEventListener('click', () => add('nyc', 'New York City (five boroughs)'));
	populate();
};

const initUrgentPricingSetting = () => {
	for (const [checkbox, panel] of [
		['#wrb_service_urgent_booking_service', '[data-urgent-pricing-setting]'],
		['#wrb_service_custom_enquiry_only', '[data-enquiry-pricing-setting]'],
	]) {
		const enabled = document.querySelector(checkbox);
		const pricingSetting = document.querySelector(panel);
		if (!enabled || !pricingSetting) continue;
		const sync = () => { pricingSetting.hidden = !enabled.checked; };
		enabled.addEventListener('change', sync);
		sync();
	}
};

const initBookingColors = () => {
	if (window.jQuery?.fn.wpColorPicker) {
		window.jQuery('.wrb-color-picker').wpColorPicker();
	}
};

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initUrgentPricingSetting);
	document.addEventListener('DOMContentLoaded', initCoveragePicker);
	document.addEventListener('DOMContentLoaded', initBookingColors);
} else {
	initUrgentPricingSetting();
	initCoveragePicker();
	initBookingColors();
}

document.addEventListener('click', async (event) => {
	const button = event.target.closest('#wrb-test-google-connection');
	if (!button) {
		return;
	}

	const result = document.querySelector('#wrb-test-google-connection-result');
	if (result) {
		result.textContent = 'Testing...';
	}

	const response = await fetch(ajaxurl, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
		},
		body: new URLSearchParams({
			action: 'wrb_test_google_connection',
			nonce: button.dataset.nonce || '',
		}),
	});

	const json = await response.json();
	if (result) {
		result.textContent = (json.data && json.data.message) || 'Request failed.';
		result.classList.toggle('is-error', !json.success);
	}
});
