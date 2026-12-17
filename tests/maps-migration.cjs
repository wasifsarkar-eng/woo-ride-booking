const fs = require("node:fs");
const vm = require("node:vm");
const assert = require("node:assert/strict");
const source = fs.readFileSync(require("node:path").join(__dirname, "../assets/js/frontend.js"), "utf8");
const section = (start, end) => source.slice(source.indexOf(start), source.indexOf(end));
const widgets = [];
const fields = {};
for (const prefix of ["pickup", "dropoff"]) {
	for (const suffix of ["address", "place_id", "country", "lat", "lng"]) {
		fields[prefix + "_" + suffix] = { value: "", after() {} };
	}
}
class Widget {
	constructor() { this.events = {}; this.classList = { add() {} }; widgets.push(this); }
	setAttribute() {}
	addEventListener(name, handler) { this.events[name] = handler; }
}
let drawnPath;
let fits = 0;
const maps = {
	Map: class { panTo() {} fitBounds() { fits++; } },
	Polyline: class { setPath(path) { drawnPath = path; } },
	LatLngBounds: class { extend() {} },
	SymbolPath: { CIRCLE: 0, FORWARD_CLOSED_ARROW: 1 },
	importLibrary: async (name) => name === "places" ? { PlaceAutocompleteElement: Widget }
		: name === "geometry" ? { encoding: { decodePath: () => [{ lat: 1, lng: 2 }, { lat: 3, lng: 4 }] } } : {},
};
const context = vm.createContext({
	fields, state: {}, routeMap: {}, mapPlaceholder: {}, quoteRefreshTimeout: null,
	window: { google: { maps }, clearTimeout() {} },
	setFeedback() {}, updateRouteMeta() {}, renderSummary() {},
});
vm.runInContext("let map, routePolyline, decodePath; let autocompleteInitialized = false;" +
	section("\tconst clearLocationSelection =", "\tconst updateRouteMeta =") +
	section("\tconst ensureMap =", "\tconst loadGoogleMaps =") +
	";globalThis.test = { initAutocomplete, drawMapRoute };", context);
const place = {
	id: "test-place", formattedAddress: "Test address, USA",
	location: { lat: () => 40.7, lng: () => -74 },
	addressComponents: [{ types: ["country"], shortText: "US" }],
	async fetchFields() {},
};
(async () => {
	await context.test.initAutocomplete();
	await context.test.initAutocomplete();
	assert.equal(context.mapPlaceholder.hidden, true, "Placeholder must not cover the Google map");
	assert.equal(widgets.length, 2, "Initialization must not duplicate inputs");
	await widgets[0].events["gmp-select"]({ placePrediction: { toPlace: () => place } });
	assert.equal(fields.pickup_place_id.value, "test-place");
	assert.equal(fields.pickup_country.value, "US");
	assert.equal(fields.pickup_lat.value, "40.7");
	context.state.quote = { route: { encoded_polyline: "test" } };
	context.test.drawMapRoute();
	assert.equal(drawnPath.length, 2);
	assert.equal(fits, 1);
	widgets[0].events.input();
	assert.equal(fields.pickup_place_id.value, "");
	assert.equal(context.state.quote, null);
	assert.equal(drawnPath.length, 0);
	let resolve;
	const pending = widgets[0].events["gmp-select"]({
		placePrediction: { toPlace: () => ({ ...place, fetchFields: () => new Promise((done) => { resolve = done; }) }) },
	});
	widgets[0].events.input();
	resolve();
	await pending;
	assert.equal(fields.pickup_place_id.value, "", "Stale details must not restore an edited selection");
	await widgets[1].events["gmp-select"]({
		placePrediction: { toPlace: () => ({ ...place, addressComponents: [{ types: ["country"], shortText: "CA" }] }) },
	});
	assert.equal(fields.dropoff_place_id.value, "", "Non-US locations must be rejected");
	widgets[0].events["gmp-error"]();
	assert.equal(fields.pickup_address.value, "");
	console.log("PASS: new Places selection, country restriction, invalidation, async race, route drawing, initialization");
})().catch((error) => { console.error(error); process.exitCode = 1; });
