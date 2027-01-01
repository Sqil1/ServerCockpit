// Le tableau de bord : premier affichage, puis mises à jour. Chargé seulement sur cette page.
import Curve from './dashboard/curve';
import Machine from './dashboard/machine';
import { serviceMessage, showBoard, showCards, showMeasures, showOverview, showServiceList } from './dashboard/panels';

const MAX_ERRORS = 5;
// Processeur et réseau comparent deux lectures, espacées d'au moins deux secondes.
const WAITING_DELAY = 2200;

class Dashboard {
    constructor(root) {
        this.root = root;
        this.url = root.dataset.monitoringUrl;
        this.errorBox = document.getElementById('monitoring-error');
        this.toggleButton = document.getElementById('toggle-monitoring');
        this.intervalSelect = document.getElementById('refresh-interval');
        this.timer = null;
        this.loading = false;
        this.running = true;
        this.errorCount = 0;

        document.getElementById('controls').hidden = false;
        document.getElementById('all-measures').open = false;
        this.curve = new Curve();
        this.machine = new Machine({
            stage: document.getElementById('machine'),
            list: document.getElementById('service-list'),
            hoodButton: document.getElementById('hood'),
            drawerList: document.querySelector('[data-machine="drawers"]'),
            message: serviceMessage,
        });

        this.toggleButton.addEventListener('click', () => (this.running ? this.pause() : this.resume()));
        this.intervalSelect.addEventListener('change', () => this.schedule());
        // Onglet caché : rien ne tourne, ni ici ni sur le serveur.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                this.cancel();
                clearTimeout(this.clockTimer);
                return;
            }
            this.tick();
            if (this.running) this.refresh();
        });

        this.update(JSON.parse(root.dataset.initial));
        this.tick();
        this.schedule();
    }

    // L'heure de la personne qui regarde, pas celle du serveur.
    tick() {
        const now = new Date();
        document.getElementById('clock').textContent = now.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        clearTimeout(this.clockTimer);
        if (!document.hidden) this.clockTimer = setTimeout(() => this.tick(), 60050 - (now.getTime() % 60000));
    }

    cancel() {
        clearTimeout(this.timer);
        this.timer = null;
    }

    // Un seul appel à la fois : le suivant n'est prévu qu'après la réponse.
    schedule() {
        this.cancel();
        if (!this.running || document.hidden) return;

        const waiting = this.root.querySelector('[data-block][data-status="waiting"]') !== null;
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
        this.toggleButton.textContent = this.running ? 'Pause' : 'Reprendre';
        document.getElementById('last-refresh').textContent = this.running ? `Mis à jour à ${this.lastTime}` : `Arrêté, chiffres de ${this.lastTime}`;
    }

    async refresh() {
        if (this.loading) return;
        this.cancel();
        this.loading = true;

        try {
            const response = await fetch(this.url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'manual',
            });
            // Une redirection mène à la page de connexion : la session est finie, réessayer ne sert à rien.
            if (response.type === 'opaqueredirect' || response.status === 401) {
                this.stop('Votre session est terminée. Rechargez la page pour vous reconnecter.');
                return;
            }
            if (!response.ok) throw new Error(`réponse ${response.status}`);

            this.update(await response.json());
            this.errorCount = 0;
            this.showError(null);
        } catch (error) {
            this.errorCount += 1;
            if (this.errorCount >= MAX_ERRORS) {
                this.stop('Le serveur ne répond plus. Le suivi est arrêté : choisissez « Reprendre » pour réessayer.');
            } else {
                this.showError('Le serveur ne répond pas. Nouvel essai dans quelques secondes. Les chiffres affichés peuvent être anciens.');
            }
        } finally {
            this.loading = false;
            this.schedule();
        }
    }

    update({ blocks, overview }) {
        this.lastTime = new Date().toLocaleTimeString('fr-FR');
        this.overview = overview;
        showMeasures(blocks, this.curve);
        showBoard(blocks);
        showOverview(overview);
        showCards(overview.cards);
        this.showServices(overview);
        this.showState();
    }

    showServices({ drawers, otherDrawers, servicesProblem }) {
        showServiceList({ drawers, otherDrawers });
        this.machine.show(drawers, servicesProblem);
    }

    // On ne sait plus rien : aucun tiroir ne reste vert, et « Tout va bien » disparaît.
    stop(message) {
        this.pause();
        this.showError(message);
        const lost = (row) => ({ ...row, state: 'État inconnu', tone: 'unknown' });
        this.showServices({ ...this.overview, drawers: this.overview.drawers.map(lost) });
        showCards(this.overview.cards.map(lost));
        document.getElementById('overview-title').textContent = 'État inconnu';
    }

    showError(message) {
        this.errorBox.hidden = message === null;
        this.errorBox.textContent = message ?? '';
    }
}

const root = document.querySelector('[data-monitoring-url]');
if (root) new Dashboard(root);
