// Remplit la page avec les données reçues. textContent partout : aucun texte n'est lu comme du HTML.
const MAIN_PROBLEMS = 5;
const MESSAGES = {
    waiting: 'Première mesure en cours...',
    unavailable: 'Mesure indisponible',
};
// Cartes réseau créées par les conteneurs et les VPN : leur trafic passe aussi par la vraie.
const VIRTUAL_NETWORK = /^(lo|veth|docker|br-|virbr|incusbr|lxdbr|lxcbr|lxc|tap|tun|wg|tailscale)/;

export const percent = (value) => `${value.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`;
const decimal = (value, digits = 2) => value.toLocaleString('fr-FR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const others = (count) => `et ${count} ${count === 1 ? 'autre' : 'autres'}`;
// « 32,00 Go » devient « 32 Go ».
const short = (size) => size.replace(/,(\d)0(?= )/, ',$1').replace(/,0(?= )/, '');

// N'écrit que si le texte change : un lecteur d'écran ne répète rien, et le navigateur ne travaille pas pour rien.
function setText(element, text) {
    if (element && element.textContent !== text) element.textContent = text;
}

function fillTemplate(name, fill) {
    const element = document.querySelector(`[data-template="${name}"]`).content.firstElementChild.cloneNode(true);
    fill((field, value) => { element.querySelector(`[data-field="${field}"]`).textContent = value; }, element);
    return element;
}

// Refait une liste seulement si ses données ont changé : la personne garde sa place au clavier.
const known = new WeakMap();
function refill(list, rows, create) {
    const signature = JSON.stringify(rows);
    if (known.get(list) === signature) return;
    known.set(list, signature);
    const focused = list.contains(document.activeElement) ? [...list.querySelectorAll('a')].indexOf(document.activeElement) : -1;
    list.replaceChildren(...rows.map(create));
    if (focused >= 0) list.querySelectorAll('a')[focused]?.focus({ preventScroll: true });
}

function createLine(title, value) {
    const line = document.createElement('div');
    [['dt', title], ['dd', value]].forEach(([tag, text]) => {
        const element = document.createElement(tag);
        element.textContent = text;
        line.append(element);
    });
    return line;
}

// --- Problèmes, sites, services

const createProblem = (problem) => fillTemplate('problem', (set, element) => {
    element.className = `problem tone-${problem.tone}`;
    element.querySelector('a').href = problem.url;
    set('title', problem.title);
    set('detail', problem.detail);
});

export function showOverview({ problems, sites, services }) {
    const section = document.getElementById('overview');
    const count = problems.length;
    setText(document.getElementById('overview-title'), count === 0 ? 'Tout va bien' : `${count} ${count === 1 ? 'problème' : 'problèmes'}`);
    refill(section.querySelector('[data-list="first"]'), problems.slice(0, MAIN_PROBLEMS), createProblem);
    refill(section.querySelector('[data-list="others"]'), problems.slice(MAIN_PROBLEMS), createProblem);
    const more = section.querySelector('.more-problems');
    more.hidden = count <= MAIN_PROBLEMS;
    setText(more.querySelector('summary'), others(count - MAIN_PROBLEMS));
    setText(section.querySelector('[data-field="sites"]'), sites);
    setText(section.querySelector('[data-field="services"]'), services);
}

export function showCards(cards) {
    const section = document.getElementById('sites');
    section.querySelector('.no-site').hidden = cards.length > 0;
    refill(section.querySelector('[data-list="cards"]'), cards, (card) => fillTemplate('card', (set, element) => {
        element.className = `card tone-${card.tone}`;
        element.href = card.url;
        ['name', 'state', 'rate', 'period'].forEach((field) => set(field, card[field]));
        const strip = element.querySelector('.card-days');
        strip.setAttribute('aria-label', card.daysText);
        strip.title = card.daysText;
        strip.replaceChildren(...card.days.map((day) => {
            const bar = document.createElement('span');
            bar.className = `day-${day}`;
            return bar;
        }));
    }));
}

export const serviceMessage = {
    show(target, problem) {
        const source = document.querySelector('#service-list [data-field="message"]');
        const link = source.querySelector('a');
        source.firstChild.textContent = problem ? 'État des services inconnu. ' : 'Aucun service suivi. ';
        link.textContent = problem ? 'Voir pourquoi' : 'En ajouter';
        target.replaceChildren(...[...source.childNodes].map((node) => node.cloneNode(true)));
    },
};

export function showServiceList({ drawers, otherDrawers }) {
    const section = document.getElementById('service-list');
    section.querySelector('[data-field="message"]').hidden = drawers.length > 0;
    refill(section.querySelector('ul'), drawers, (drawer) => fillTemplate('drawer', (set, element) => {
        element.className = `tone-${drawer.tone}`;
        element.querySelector('a').href = drawer.url;
        set('name', drawer.name);
        set('state', drawer.state);
    }));
    const link = document.getElementById('other-drawers');
    link.hidden = otherDrawers === 0;
    setText(link, others(otherDrawers));
}

// --- Mesures

function showLive(name, { status, data }, text, value) {
    const block = document.querySelector(`[data-live="${name}"]`);
    block.dataset.status = status;
    setText(block.querySelector('[data-field="value"]'), status === 'ok' ? text(data) : 'Indisponible');
    const level = block.querySelector('progress');
    const amount = status === 'ok' ? value(data) : 0;
    level.value = Math.min(100, amount);
    level.classList.toggle('is-high', amount > 90);
}

function showNetwork({ status, data }) {
    const main = status === 'ok' ? data.find(({ name }) => !VIRTUAL_NETWORK.test(name)) ?? data[0] : null;
    document.querySelectorAll('[data-field="network"]').forEach((element) => {
        element.hidden = main === null;
        if (main === null) return;
        const strong = (text) => Object.assign(document.createElement('strong'), { textContent: text });
        element.title = `Interface ${main.name}`;
        element.replaceChildren('Réseau ', strong(short(main.received)), ' reçus, ', strong(short(main.sent)), ' envoyés');
    });
}

const DETAILS = {
    cpu: (data, set, list) => refill(list, data.cores, (core) => createLine(core.name, percent(core.percentage))),
    memory(data, set) {
        set('percentage', percent(data.percentage));
        Object.entries(data.formatted).forEach(([field, value]) => set(field, value));
    },
    disk: (...args) => DETAILS.memory(...args),
    network: (data, set, list) => refill(list, data, (row) => createLine(row.name, `${row.received}, ${row.sent}`)),
    load(data, set) {
        ['load1', 'load5', 'load15'].forEach((name) => set(name, `${decimal(data[name])} (${percent(data[`${name}_percent`])})`));
        set('processes', `${data.running_processes} / ${data.total_processes}`);
    },
    system: (data, set) => Object.entries(data).forEach(([field, value]) => set(field, String(value))),
};

function showDetails(name, { status, data }) {
    const block = document.querySelector(`[data-block="${name}"]`);
    block.dataset.status = status;
    const values = block.querySelector('[data-values]');
    values.hidden = status !== 'ok';
    const message = block.querySelector('[data-message]');
    message.hidden = status === 'ok';
    setText(message, MESSAGES[status] ?? '');
    if (status === 'ok') DETAILS[name](data, (field, value) => setText(block.querySelector(`[data-field="${field}"]`), value), values);
}

function showHost({ status, data }) {
    const host = document.querySelector('.host');
    host.hidden = status !== 'ok';
    if (status !== 'ok') return;
    setText(host.querySelector('[data-field="hostname"]'), data.hostname);
    const [days, rest] = data.uptime.split(' j ');
    setText(host.querySelector('[data-field="uptime"]'), days === '0' ? rest : `${days} ${days === '1' ? 'jour' : 'jours'}`);
}

export function showMeasures(blocks, curve) {
    Object.entries(blocks).forEach(([name, block]) => showDetails(name, block));
    const { cpu, memory, disk, load, network, system } = blocks;

    const cpuBlock = document.querySelector('[data-live="cpu"]');
    cpuBlock.dataset.status = cpu.status;
    setText(cpuBlock.querySelector('[data-field="total"]'), cpu.status === 'ok' ? String(Math.round(cpu.data.total)) : '–');
    if (cpu.status === 'ok') curve.add(cpu.data.total);
    else if (curve.points.length === 0) setText(document.getElementById('curve-text'), MESSAGES[cpu.status]);

    const cores = system.status === 'ok' ? ` sur ${system.data.cpu_cores}` : '';
    showLive('memory', memory, (data) => `${Math.round(data.percentage)} %`, (data) => data.percentage);
    showLive('disk', disk, (data) => `${Math.round(data.percentage)} %`, (data) => data.percentage);
    showLive('load', load, (data) => decimal(data.load1, 1) + cores, (data) => data.load1_percent);
    showNetwork(network);
    showHost(system);
}

// --- Sous le capot

const MAX_NUMBERED_CORES = 32;

export function showBoard({ cpu, memory, disk }) {
    const part = (name) => document.querySelector(`[data-board="${name}"]`);
    const grid = part('cores');
    const cores = cpu.status === 'ok' ? cpu.data.cores.map((core) => Math.round(core.percentage)) : [];
    if (grid.childElementCount !== cores.length) {
        // Des cases à peu près carrées, et si possible aucune ligne incomplète : 8 cœurs font 4 x 2.
        const [width, height] = window.matchMedia('(max-width: 599px)').matches ? [260, 130] : [222, 182];
        const wanted = Math.max(1, Math.ceil(Math.sqrt((cores.length * width) / height)));
        const columns = [wanted, wanted + 1, wanted - 1].find((count) => count > 0 && cores.length % count === 0) ?? wanted;
        const lines = Math.max(1, Math.ceil(cores.length / columns));
        grid.style.setProperty('--columns', columns);
        grid.style.setProperty('--core-gap', `${cores.length > 8 ? 5 : 8}px`);
        grid.style.setProperty('--core-text', `${Math.round(Math.min(28, (0.6 * width) / columns, (0.66 * height) / lines))}px`);
        grid.replaceChildren(...cores.map(() => document.createElement('span')));
    }
    cores.forEach((value, i) => {
        const cell = grid.children[i];
        setText(cell, cores.length <= MAX_NUMBERED_CORES ? String(value) : '');
        cell.className = value > 50 ? 'is-high' : value > 25 ? 'is-mid' : '';
    });
    const plural = cores.length > 1 ? 'cœurs' : 'cœur';
    setText(part('cpu'), cores.length === 0 ? 'Cœurs : pas encore de mesure' : cores.length > MAX_NUMBERED_CORES ? `${cores.length} ${plural}, pic ${Math.max(...cores)} %` : `${cores.length} ${plural}, en %`);

    const fill = (name, block) => part(`${name}-fill`).style.setProperty('--fill', block.status === 'ok' ? (block.data.percentage / 100).toFixed(3) : 0);
    fill('memory', memory);
    fill('disk', disk);
    if (memory.status === 'ok') {
        const [used, total] = [short(memory.data.formatted.used), short(memory.data.formatted.total)];
        const sameUnit = used.split(' ')[1] === total.split(' ')[1];
        setText(part('memory'), `Mémoire ${sameUnit ? used.split(' ')[0] : used} / ${total}`);
    } else setText(part('memory'), 'Mémoire indisponible');
    setText(part('disk'), disk.status === 'ok' ? `Disque ${Math.round(disk.data.percentage)} %` : 'Indisponible');
}
