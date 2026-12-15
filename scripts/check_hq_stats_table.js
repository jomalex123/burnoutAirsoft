const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../assets/js/hq.js'), 'utf8');
const fields = ['full_name', 'document_key', 'games_played', 'rifleman', 'marksman', 'support_count', 'sniper', 'shield'];
const stats = Array.from({ length: 31 }, (_, i) => ({
    full_name: 'Jugador ' + (i + 1), document_key: 'TEST' + i, skill: i % 2, games_played: i,
    source_key: 'TEST' + i, revision: 1, rifleman: 0, marksman: 0, support_count: 0, sniper: 0, shield: 0
}));

function element() {
    return {
        children: [], parentElement: { setAttribute() {} }, classList: { toggle() {} },
        addEventListener(event, callback) { this[event] = callback; },
        replaceChildren() { this.children = []; },
        append(item) { this.children.push(item); },
        insertRow() { const row = element(); this.append(row); return row; },
        insertCell() { return this.insertRow(); },
        setAttribute(key, value) { this[key] = value; },
        removeAttribute(key) { delete this[key]; },
        querySelectorAll() { return this.children; }
    };
}

const buttons = fields.map(statsSort => ({ ...element(), dataset: { statsSort } }));
const body = element(), size = element(), count = element(), pages = element();
const controls = { tbody: body, select: size, '[role=status]': count, '.admin-registration-pages': pages,
    '[data-stats-filter]': element(), template: { content: { cloneNode() {
        return { ...element(), dataset: { action: 'skill' }, title: 'Habilidad' };
    } } } };
const panel = {
    querySelector: key => controls[key],
    querySelectorAll: key => key === '[data-stats-sort]' ? buttons : []
};
size.value = '5';
pages.querySelector = () => ({ focus() {} });
const context = { panel, document: {}, node: element, api: async (action, data, post) => {
    if (action === 'player_stats_save') {
        const player = stats.find(item => item.source_key === data.source_key);
        assert.equal(post, true);
        assert.equal(player.revision, data.revision);
        player.skill = Number(data.skill);
        player.revision++;
    }
    return { stats };
} };
const start = source.indexOf('function initStatsTable(');
const end = source.indexOf("root.addEventListener('burnout:hq-section'", start);
const code = source.match(/function normalizeCatalog[^\n]+/)[0] + '\n' +
    source.slice(start, end).replace('function matches(player)', 'thisTest.setFilters = values => { filters = values; render(); }; function matches(player)');
context.thisTest = {};
async function check() {
    await vm.runInNewContext(code + '\ninitStatsTable(panel)()', context);
    assert.equal(body.children.length, 5);
    assert.equal(body.children[0].children[1].textContent, 'TEST0');
    const star = () => body.children[0].children[8].children[0];
    assert.equal(body.children[0].children.length, 9);
    assert.equal(star()['aria-pressed'], 'false');
    await star().click();
    assert.equal(star()['aria-pressed'], 'true');
    await star().click();
    assert.equal(star()['aria-pressed'], 'false');
    assert.equal(pages.children.length, 7);
    pages.click({ target: { matches: () => true, textContent: '2' } });
    assert.equal(body.children[0].children[0].textContent, 'Jugador 6');
    for (const limit of [10, 15]) {
        size.value = String(limit);
        size.change();
        assert.equal(body.children.length, limit);
    }
    for (const button of buttons) {
        button.click();
        button.click();
    }
    buttons[2].click();
    buttons[2].click();
    assert.equal(body.children[0].children[2].textContent, 30);
    context.thisTest.setFilters({ document_key: 'test-20' });
    assert.equal(count.textContent, '1 de 31 jugadores');
    assert.equal(body.children[0].children[1].textContent, 'TEST20');
    context.thisTest.setFilters({ skill: '1' });
    assert.equal(count.textContent, '15 de 31 jugadores');
    await star().click();
    assert.equal(count.textContent, '14 de 31 jugadores');
    context.thisTest.setFilters({ full_name: 'JUGADOR', skill: '0', document_key: 'test-0' });
    assert.equal(count.textContent, '1 de 31 jugadores');
    context.thisTest.setFilters({ full_name: 'JUGADOR', skill: '1', document_key: 'test-0' });
    assert.equal(count.textContent, '0 de 31 jugadores');
    assert.equal(pages.parentElement.hidden, true);
    console.log('OK: orden, filtros combinados, contador y paginación de jugadores.');
}
check().catch(error => { console.error(error); process.exitCode = 1; });
