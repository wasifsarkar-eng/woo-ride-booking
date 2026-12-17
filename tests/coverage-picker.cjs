const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/admin.js'), 'utf8');
class Element {
	constructor(tag) { this.tag = tag; this.children = []; this.events = {}; }
	append(...children) { this.children.push(...children); }
	addEventListener(event, handler) { this.events[event] = handler; }
	querySelectorAll(tag) { return this.children.flatMap(child => typeof child === 'string' ? [] : [ ...(child.tag === tag ? [child] : []), ...child.querySelectorAll(tag) ]); }
}
class Option {
	constructor(text, value) { this.text = text; this.value = value; }
}
const state = new Element('select');
state.options = [new Option('New York', 'NY'), new Option('New Jersey', 'NJ')];
state.value = 'NY';
state.selectedIndex = 0;
const county = new Element('select');
county.replaceChildren = option => { county.options = [option]; county.selectedIndex = 0; county.value = option.value; };
county.add = option => county.options.push(option);
const selected = new Element('div');
const add = new Element('button');
const nyc = new Element('button');
const picker = {
	dataset: { fieldName: 'wrb_settings[service_areas][]' },
	querySelector: selector => ({ '[data-coverage-state]': state, '[data-coverage-county]': county, '[data-coverage-selected]': selected, '[data-coverage-add]': add, '[data-coverage-nyc]': nyc }[selector]),
};
const counties = JSON.parse(fs.readFileSync(path.join(__dirname, '../data/us-counties-2024.json'), 'utf8'));
vm.runInNewContext(source.slice(0, source.indexOf('const initUrgentPricingSetting')) + ';initCoveragePicker();', {
	document: { querySelector: () => picker, createElement: tag => new Element(tag) },
	window: { wrbCoverage: { counties, allState: 'Entire State' } }, Option,
});
assert.equal(county.options.length, 63);
county.selectedIndex = county.options.findIndex(option => option.value === 'NY|Westchester County');
county.value = county.options[county.selectedIndex].value;
add.events.click();
assert.equal(selected.querySelectorAll('input')[0].value, 'NY|Westchester County');
assert.equal(selected.querySelectorAll('input')[0].name, 'wrb_settings[service_areas][]');
selected.querySelectorAll('input')[0].checked = false;
add.events.click();
assert.equal(selected.querySelectorAll('input').length, 1);
assert.equal(selected.querySelectorAll('input')[0].checked, true);
state.value = 'NJ';
state.selectedIndex = 1;
state.events.change();
assert.equal(county.options.length, 22);
assert.equal(county.value, 'NJ');
add.events.click();
nyc.events.click();
assert.deepEqual(selected.querySelectorAll('input').map(input => input.value), ['NY|Westchester County', 'NJ', 'nyc']);
console.log('PASS: county population, state switching, selection, duplicate prevention, rechecking and NYC shortcut');
