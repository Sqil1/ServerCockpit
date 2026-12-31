// Met à jour le tableau de bord. Chargé seulement sur cette page.
const MAX_ERRORS = 5;
// Processeur et réseau comparent deux lectures, espacées d'au moins deux secondes.
const WAITING_DELAY = 2200;
const MESSAGES = {
    waiting: 'Première mesure en cours...',
    unavailable: 'Mesure indisponible',
};

const percent = (value) => `${value.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`;
const decimal = (value) => value.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function setBar(bar, value) {
    bar.style.width = `${Math.min(100, value)}%`;
    bar.classList.toggle('bg-danger', value > 90);
    bar.classList.toggle('bg-warning', value > 70 && value <= 90);
    bar.classList.toggle(bar.dataset.tone, value <= 70);
    bar.parentElement.setAttribute('aria-valuenow', String(Math.min(100, value)));
}

// Copie le modèle <template> du bloc et remplit chaque copie. textContent : aucun texte n'est lu comme du HTML.
function fillList(block, rows, fill) {
    const list = block.querySelector('[data-list]');
    const template = block.querySelector('template');
    list.replaceChildren(...rows.map((row) => {
        const element = template.content.cloneNode(true);
        fill((name, value) => { element.querySelector(`[data-field="${name}"]`).textContent = value; }, row, element);
        return element;
    }));
}

const RENDERERS = {
    cpu(block, data, set, bar) {
        set('total', percent(data.total));
        bar('total', data.total);
        fillList(block, data.cores, (setCore, core, element) => {
            setCore('name', core.name);
            setCore('percentage', percent(core.percentage));
            setBar(element.querySelector('[data-bar]'), core.percentage);
        });
    },
    memory(block, data, set, bar) {
        set('percentage', percent(data.percentage));
        bar('percentage', data.percentage);
        Object.entries(data.formatted).forEach(([name, value]) => set(name, value));
    },
    disk(...args) {
        RENDERERS.memory(...args);
    },
    network(block, data) {
        fillList(block, data, (setInterface, row) => {
            setInterface('name', row.name);
            setInterface('received', row.received);
            setInterface('sent', row.sent);
        });
    },
    load(block, data, set, bar) {
        ['load1', 'load5', 'load15'].forEach((name) => {
            set(name, `${decimal(data[name])} (${percent(data[`${name}_percent`])})`);
            bar(name, data[`${name}_percent`]);
        });
        set('processes', `${data.running_processes} / ${data.total_processes}`);
    },
    system(block, data, set) {
        Object.entries(data).forEach(([name, value]) => set(name, value));
    },
};

function updateOverview({ problems, sites, services }) {
    const section = document.getElementById('overview');
    fillList(section, problems, (set, problem, element) => {
        ['state', 'name', 'kind', 'detail'].forEach((field) => set(field, problem[field]));
        element.querySelector('[data-field="name"]').setAttribute('href', problem.url);
        const badge = element.querySelector('[data-field="badge"]');
        badge.className = `state-badge state-${problem.tone}`;
        badge.querySelector('i').className = `fas ${problem.icon}`;
    });
    section.querySelector('[data-field="none"]').hidden = problems.length > 0;
    section.querySelector(':scope > p > [data-field="sites"]').textContent = sites;
    section.querySelector(':scope > p > [data-field="services"]').textContent = services;
}

class DashboardMonitoring {
    constructor(root) {
        this.root = root;
        this.url = root.dataset.monitoringUrl;
        this.errorBox = document.getElementById('monitoring-error');
        this.toggleButton = document.getElementById('toggle-monitoring');
        this.refreshButton = document.getElementById('manual-refresh');
        this.intervalSelect = document.getElementById('refresh-interval');
        this.timer = null;
        this.loading = false;
        this.running = true;
        this.errorCount = 0;

        root.querySelectorAll('[data-bar]').forEach((bar) => setBar(bar, Number(bar.dataset.value)));

        this.toggleButton.addEventListener('click', () => (this.running ? this.pause() : this.resume()));
        this.refreshButton.addEventListener('click', () => this.refresh());
        this.intervalSelect.addEventListener('change', () => this.schedule());
        // Onglet caché : inutile de faire travailler le serveur.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) this.cancel();
            else if (this.running) this.refresh();
        });
        document.getElementById('toggle-cpu-details').addEventListener('click', (event) => {
            const details = document.getElementById('cpu-details');
            details.hidden = !details.hidden;
            event.currentTarget.classList.toggle('active', !details.hidden);
            event.currentTarget.setAttribute('aria-expanded', String(!details.hidden));
        });

        this.showTime();
        this.schedule();
    }

    // L'heure de la personne qui regarde, pas celle du serveur.
    showTime() {
        document.getElementById('last-refresh').textContent = new Date().toLocaleTimeString('fr-FR');
    }

    cancel() {
        clearTimeout(this.timer);
        this.timer = null;
    }

    // Un seul appel à la fois : le suivant n'est prévu qu'après la réponse.
    schedule() {
        this.cancel();
        if (!this.running || document.hidden) return;

        const waiting = this.root.querySelector('[data-status="waiting"]') !== null;
        const delay = Number(this.intervalSelect.value) * 1000;
        this.timer = setTimeout(() => this.refresh(), waiting ? Math.min(WAITING_DELAY, delay) : delay);
    }

    pause() {
        this.running = false;
        this.cancel();
        this.showState();
    }

    resume() {
        this.running = true;
        this.errorCount = 0;
        this.showState();
        this.refresh();
    }

    showState() {
        const icon = document.createElement('i');
        icon.className = this.running ? 'fas fa-pause' : 'fas fa-play';
        this.toggleButton.replaceChildren(icon, this.running ? ' Pause' : ' Reprendre');
        this.toggleButton.classList.toggle('btn-warning', this.running);
        this.toggleButton.classList.toggle('btn-success', !this.running);
    }

    async refresh() {
        if (this.loading) return;
        this.cancel();
        this.loading = true;
        const icon = this.refreshButton.querySelector('i');
        icon.classList.add('fa-spin');

        try {
            const response = await fetch(this.url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'manual',
            });
            // Une redirection mène à la page de connexion : la session est finie, réessayer ne sert à rien.
            if (response.type === 'opaqueredirect' || response.status === 401) {
                this.pause();
                this.showError('Votre session est terminée. Rechargez la page pour vous reconnecter.');
                return;
            }
            if (!response.ok) throw new Error(`réponse ${response.status}`);

            const { blocks, overview } = await response.json();
            this.update(blocks);
            updateOverview(overview);
            this.errorCount = 0;
            this.showError(null);
        } catch (error) {
            this.errorCount += 1;
            if (this.errorCount >= MAX_ERRORS) {
                this.pause();
                this.showError('Le serveur ne répond plus. Le suivi est arrêté : choisissez « Reprendre » pour réessayer.');
            } else {
                this.showError('Le serveur ne répond pas. Nouvel essai dans quelques secondes. Les chiffres affichés peuvent être anciens.');
            }
        } finally {
            this.loading = false;
            icon.classList.remove('fa-spin');
            this.schedule();
        }
    }

    update(blocks) {
        Object.entries(blocks).forEach(([name, { status, data }]) => {
            const block = this.root.querySelector(`[data-block="${name}"]`);
            block.dataset.status = status;
            block.querySelector('.widget-values').hidden = status !== 'ok';
            const message = block.querySelector('.widget-message');
            message.hidden = status === 'ok';
            message.textContent = MESSAGES[status] ?? '';

            if (status === 'ok') {
                const set = (field, value) => {
                    const element = block.querySelector(`[data-field="${field}"]`);
                    if (element) element.textContent = value;
                };
                RENDERERS[name](block, data, set, (field, value) => setBar(block.querySelector(`[data-bar="${field}"]`), value));
            }
        });
        this.showTime();
    }

    showError(message) {
        this.errorBox.hidden = message === null;
        this.errorBox.textContent = message ?? '';
    }
}

const root = document.querySelector('[data-monitoring-url]');
if (root) new DashboardMonitoring(root);
