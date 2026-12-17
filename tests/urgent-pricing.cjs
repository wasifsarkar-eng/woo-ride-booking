const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/frontend.js'), 'utf8');
const section = (start, end) => {
	assert.ok(source.includes(start) && source.includes(end));
	return source.slice(source.indexOf(start), source.indexOf(end));
};
const card = { dataset: {} };
const context = vm.createContext({
	getSelectedServiceCard: () => card,
	window: { wrbBooking: { currency: '$' } },
	state: { serviceTitle: 'Test', quote: { route: { distance_miles: 10, duration_text: '20 minutes' } } },
	summaryContent: {}, reviewPanel: {},
	vehicleResults: { querySelectorAll: () => [] },
	fields: Object.fromEntries(['pickup_address', 'dropoff_address', 'pickup_date', 'pickup_time'].map(key => [key, { value: 'Test' }])),
	getTipSummaryLabel: () => 'None',
	syncSummaryVisibility: value => { context.breakdownAvailable = value; },
});
vm.runInContext(section('\tconst escapeHtml =', '\tconst getTodayDate =') +
	section('\tconst renderSummary =', '\tconst request =') +
	';globalThis.test = { shouldShowVehiclePricing, isQuoteOnlyVehicle, renderSummary, renderVehicles, renderReview };', context);

for (const urgent of [false, true]) {
	for (const show of [undefined, '0', '1']) {
		for (const quoteOnly of [false, true]) {
			card.dataset = { urgentBookingService: urgent ? '1' : '0', urgentShowPricing: show };
			const entry = { vehicle: { id: 1, name: 'Car', quote_only: quoteOnly }, pricing: { final_fare: 123, surcharges: {} } };
			context.state.selectedVehicle = entry;
			context.state.quote.vehicles = [entry];
			const visible = urgent ? show === '1' : !quoteOnly;
			assert.equal(context.test.shouldShowVehiclePricing(entry), visible);
			assert.equal(context.test.isQuoteOnlyVehicle(entry), urgent || quoteOnly, 'Price option changed approval requirement');
			context.test.renderSummary();
			context.test.renderVehicles();
			context.test.renderReview();
			assert.equal(context.breakdownAvailable, visible);
			assert.equal(context.summaryContent.innerHTML.includes('$123.00'), visible);
			assert.equal(context.vehicleResults.innerHTML.includes('$123.00'), visible);
			assert.equal(context.reviewPanel.hidden, !visible);
			assert.equal(context.reviewPanel.innerHTML.includes('$123.00'), visible);
			if (urgent && visible) assert.ok(context.reviewPanel.innerHTML.includes('subject to approval'));
		}
	}
}
assert.equal(context.test.shouldShowVehiclePricing(null), false);

card.dataset = { urgentBookingService: '0', customEnquiryOnly: '1' };
context.state.selectedVehicle.vehicle.quote_only = false;
assert.equal(context.test.isQuoteOnlyVehicle(context.state.selectedVehicle), true);
assert.equal(context.test.shouldShowVehiclePricing(context.state.selectedVehicle), false);
context.test.renderVehicles();
assert.ok(context.vehicleResults.innerHTML.includes('Send an Enquiry'));
card.dataset.customEnquiryOnly = '0';
assert.equal(context.test.isQuoteOnlyVehicle(context.state.selectedVehicle), false);
assert.equal(context.test.shouldShowVehiclePricing(context.state.selectedVehicle), true);

for (const urgent of ['0', '1']) {
	for (const urgentPrice of ['0', '1']) {
		for (const enquiryPrice of ['0', '1']) {
			for (const vehicleQuoteOnly of [false, true]) {
				card.dataset = { customEnquiryOnly: '1', enquiryShowPricing: enquiryPrice, urgentBookingService: urgent, urgentShowPricing: urgentPrice };
				context.state.selectedVehicle.vehicle.quote_only = vehicleQuoteOnly;
				const visible = (urgent === '1' ? urgentPrice : enquiryPrice) === '1';
				assert.equal(context.test.shouldShowVehiclePricing(context.state.selectedVehicle), visible);
				assert.equal(context.test.isQuoteOnlyVehicle(context.state.selectedVehicle), true, 'Enquiry must not enable checkout');
				context.test.renderVehicles();
				context.test.renderSummary();
				context.test.renderReview();
				assert.equal(context.vehicleResults.innerHTML.includes('Estimated Fare: $123.00'), visible);
				assert.equal(context.summaryContent.innerHTML.includes('$123.00'), visible);
				assert.equal(context.reviewPanel.hidden, !visible);
				assert.equal(context.reviewPanel.innerHTML.includes('subject to approval'), visible);
			}
		}
	}
}

const urgentInput = { checked: false, addEventListener: (name, fn) => { urgentInput.change = fn; } };
const setting = {};
const enquiryInput = { checked: false, addEventListener: (name, fn) => { enquiryInput.change = fn; } };
const enquirySetting = {};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/js/admin.js'), 'utf8'), {
	window: {},
	document: { readyState: 'complete', addEventListener() {}, querySelector: selector => ({
		'#wrb_service_urgent_booking_service': urgentInput, '[data-urgent-pricing-setting]': setting,
		'#wrb_service_custom_enquiry_only': enquiryInput, '[data-enquiry-pricing-setting]': enquirySetting,
	}[selector] || null) },
});
assert.equal(setting.hidden, true);
urgentInput.checked = true;
urgentInput.change();
assert.equal(setting.hidden, false);
urgentInput.checked = false;
urgentInput.change();
assert.equal(setting.hidden, true);
console.log('PASS: urgent/regular/quote-only pricing matrix, renderers, approval requirements and admin toggle');
assert.equal(enquirySetting.hidden, true);
enquiryInput.checked = true;
enquiryInput.change();
assert.equal(enquirySetting.hidden, false);
assert.equal(setting.hidden, true, 'Enquiry toggle changed urgent setting');
enquiryInput.checked = false;
enquiryInput.change();
assert.equal(enquirySetting.hidden, true);
console.log('PASS: enquiry pricing matrix, urgent precedence, estimates and independent admin toggle');
