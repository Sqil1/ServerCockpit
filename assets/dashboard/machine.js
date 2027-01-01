// La machine en 3D : positions des tiroirs, pose, capot. Les formes et les couleurs sont dans _machine.scss.
const PERSPECTIVE = 1700;
// Rotations permises, en degrés. La façade reste toujours tournée vers la personne.
const YAW = 62;
const PITCH = [-72, -4];
const DRAG_START = 6;

const DESKTOP = { width: 720, depth: 460, left: 62, right: 14, gap: 10, rowGap: 14, edge: 16, bay: 92, out: 78, closed: [-13, -13], open: [-8, -58], openScale: 0.86 };
// Téléphone : vue de face, et le dessus presque à plat quand le capot est ouvert.
const PHONE = { width: 340, depth: 420, left: 40, right: 10, gap: 8, rowGap: 9, edge: 11, bay: 80, out: 26, closed: [0, -4], open: [0, -72], openScale: 1 };

const clamp = (value, min, max) => Math.max(min, Math.min(max, value));
const rows = (count, columns) => Math.ceil(count / columns);

// « exemple-web.service » : la fin n'apprend rien. Le nom complet reste lu et montré au survol.
const shortName = (name) => name.replace(/\.service$/, '');

// Taille occupée à l'écran par la boîte (w, h, d), pour une pose et une échelle.
function projectedBox({ w, h, d }, [yaw, pitch], scale, shift) {
    const [a, b] = [(yaw * Math.PI) / 180, (pitch * Math.PI) / 180];
    const points = [];
    [-w / 2, w / 2].forEach((x) => [-h / 2, h / 2].forEach((y) => [-d / 2, d / 2].forEach((z0) => {
        const z = z0 + shift;
        const x1 = x * Math.cos(a) + z * Math.sin(a);
        const z1 = -x * Math.sin(a) + z * Math.cos(a);
        const y2 = y * Math.cos(b) - z1 * Math.sin(b);
        const z2 = y * Math.sin(b) + z1 * Math.cos(b);
        const k = PERSPECTIVE / (PERSPECTIVE - z2 * scale);
        points.push([x1 * scale * k, y2 * scale * k]);
    })));
    const [xs, ys] = [points.map((p) => p[0]), points.map((p) => p[1])];
    return { width: 2 * Math.max(...xs.map(Math.abs)), top: -Math.min(...ys), bottom: Math.max(...ys) };
}

export default class Machine {
    constructor({ stage, list, hoodButton, drawerList, message }) {
        Object.assign(this, { stage, list, hoodButton, drawerList, message });
        this.scene = stage.querySelector('.machine-scene');
        this.body = stage.querySelector('.machine');
        this.messageBox = stage.querySelector('[data-machine="message"]');
        this.phoneQuery = window.matchMedia('(max-width: 599px)');
        this.isOpen = false;
        this.drawers = [];
        this.signature = null;
        this.pose = null;

        stage.hidden = false;
        hoodButton.hidden = false;
        list.hidden = true;
        hoodButton.addEventListener('click', () => this.toggleHood());
        this.listenToRotation();
        new ResizeObserver(() => this.layout()).observe(stage.parentElement);
        // Les noms se mesurent avec la bonne police.
        document.fonts.ready.then(() => this.layout());
    }

    get size() {
        return this.phoneQuery.matches ? PHONE : DESKTOP;
    }

    // --- Tiroirs

    show(drawers, problem) {
        const signature = JSON.stringify(drawers.map(({ name, exactName, url }) => [name, exactName, url]));
        if (signature !== this.signature) {
            this.signature = signature;
            this.drawers = drawers.map((drawer) => this.createDrawer(drawer));
            this.drawerList.replaceChildren(...this.drawers.map(({ item }) => item));
            this.message.show(this.messageBox, problem);
            this.messageBox.hidden = drawers.length > 0;
            this.drawerList.hidden = drawers.length === 0;
            this.setState(drawers);
            this.layout();
            return;
        }
        this.setState(drawers);
    }

    setState(drawers) {
        drawers.forEach(({ tone, state }, i) => {
            const { item, stateText } = this.drawers[i];
            item.classList.remove('tone-ok', 'tone-warning', 'tone-danger', 'tone-unknown');
            item.classList.add(`tone-${tone}`);
            if (stateText.textContent !== state) stateText.textContent = state;
        });
    }

    createDrawer({ name, exactName, url }) {
        const create = (tag, className, parent) => {
            const element = document.createElement(tag);
            element.className = className;
            parent?.append(element);
            return element;
        };
        const item = create('li', 'drawer');
        const link = create('a', 'drawer-link', item);
        link.href = url;
        link.title = exactName;
        link.draggable = false;
        ['drawer-top', 'drawer-cheek is-left', 'drawer-cheek is-right'].forEach((side) => create('span', side, link));
        const face = create('span', 'drawer-face', link);
        create('span', 'led', face);
        const nameText = create('span', 'drawer-name', face);
        nameText.textContent = shortName(name);
        // Un espace, pour que le nom et l'état ne soient pas lus collés.
        face.append(' ');
        const stateText = create('span', 'drawer-state', face);
        return { item, nameText, stateText, hasShortName: name !== exactName };
    }

    // --- Mise en place

    layout() {
        const isPhone = this.size === PHONE;
        const count = this.drawers.length;
        // Lecture, puis écriture : le navigateur ne calcule la page qu'une fois.
        this.stage.hidden = false;
        this.list.hidden = true;
        // 4 tiroirs : deux sur deux, plutôt que trois et un.
        this.place(Math.max(1, Math.min(count, isPhone || count === 4 ? 2 : 3)));
        let tooLong = this.longDrawers();
        // Un nom court tient toujours sur un tiroir de toute la largeur, au besoin coupé entre deux lettres.
        if (isPhone && tooLong.length > 0 && tooLong.every(({ hasShortName }) => hasShortName)) {
            this.place(1);
            this.drawers.forEach(({ item, hasShortName }) => item.classList.toggle('breaks', hasShortName));
            tooLong = this.longDrawers();
        }
        const useList = isPhone && tooLong.length > 0;
        if (!isPhone) tooLong.forEach(({ item, hasShortName }) => item.classList.add('is-long', ...(hasShortName ? ['breaks'] : [])));
        this.stage.hidden = useList;
        this.list.hidden = !useList;
        this.hoodButton.hidden = useList;
        // Mettre en place n'est pas un mouvement : seuls le capot et la fin d'une rotation glissent.
        this.stage.classList.remove('glides');
        if (!useList) this.resetPose();
    }

    longDrawers() {
        return this.drawers.filter(({ nameText }) => nameText.scrollWidth > nameText.clientWidth || nameText.scrollHeight > nameText.clientHeight + 2);
    }

    place(columns) {
        const size = this.size;
        const count = this.drawers.length;
        const isPhone = size === PHONE;
        const rowCount = Math.max(1, rows(count, columns));
        const height = count === 0 ? (isPhone ? 130 : 230) : 2 * size.edge + rowCount * (size.bay + size.rowGap) - size.rowGap;
        const width = (size.width - size.left - size.right - size.gap * (columns - 1)) / columns;

        this.box = { w: size.width, h: height, d: size.depth };
        this.stage.classList.toggle('is-phone', isPhone);
        this.scene.style.setProperty('--w', `${size.width}px`);
        this.scene.style.setProperty('--h', `${height}px`);
        this.scene.style.setProperty('--d', `${size.depth}px`);
        this.scene.style.setProperty('--out', `${size.out}px`);
        this.scene.style.setProperty('--power-x', isPhone ? '12px' : '17px');

        this.drawers.forEach(({ item }, i) => {
            item.classList.remove('is-long', 'breaks');
            Object.assign(item.style, {
                left: `${size.left + (i % columns) * (width + size.gap)}px`,
                top: `${size.edge + Math.floor(i / columns) * (size.bay + size.rowGap)}px`,
                width: `${width}px`,
                height: `${size.bay}px`,
            });
        });
    }

    // La plus grande échelle qui tient dans la place disponible, sans dépasser celle de la maquette.
    fit() {
        const size = this.size;
        const isPhone = size === PHONE;
        const available = this.stage.parentElement.clientWidth;
        const pose = this.isOpen ? size.open : size.closed;
        const shift = this.shift();
        let scale = isPhone ? 1.1 : Math.min(window.innerWidth >= 1800 ? 1.15 : 1, available / 890);
        if (this.isOpen) scale *= size.openScale;

        if (isPhone) {
            while (scale > 0.3 && projectedBox(this.box, pose, scale, shift).width > available - 4) scale -= 0.01;
            const { top, bottom } = projectedBox(this.box, pose, scale, shift);
            this.setStageHeight(top + bottom + 44, (top + 16) / (top + bottom + 44));
            return scale;
        }

        // Une machine haute a droit à un peu plus de place, puis elle rétrécit.
        const base = (window.innerWidth >= 1800 ? 640 : 560) * Math.max(0.62, Math.min(1, available / 890));
        const limit = base + Math.max(0, this.box.h - 230) * 0.45;
        let box = projectedBox(this.box, pose, scale, shift);
        while (scale > 0.3 && box.top + box.bottom > limit - 70) {
            scale -= 0.01;
            box = projectedBox(this.box, pose, scale, shift);
        }
        this.setStageHeight(limit, 0.45);
        // Haute, la machine se centre sur ce qu'elle occupe vraiment.
        if (this.box.h > 230 || this.isOpen) this.setStageHeight(limit, Math.max(0.3, Math.min(0.6, (box.top + (limit - box.top - box.bottom) * 0.4) / limit)));
        return scale;
    }

    setStageHeight(height, center) {
        this.stage.style.height = `${Math.round(height)}px`;
        this.body.style.top = `${(center * 100).toFixed(1)}%`;
    }

    // Sur téléphone, la façade est posée sur l'écran : ses lettres gardent leur taille.
    shift() {
        return this.size === PHONE && !this.isOpen ? -PHONE.depth / 2 : 0;
    }

    // --- Pose

    resetPose() {
        const [yaw, pitch] = this.isOpen ? this.size.open : this.size.closed;
        this.scale = this.fit();
        this.pose = { yaw, pitch };
        this.applyPose();
    }

    applyPose() {
        const { yaw, pitch } = this.pose;
        this.body.style.transform = `scale(${this.scale.toFixed(3)}) rotateX(${pitch.toFixed(1)}deg) rotateY(${yaw.toFixed(1)}deg) translateZ(${this.shift()}px)`;
        this.stage.classList.toggle('shows-left', yaw > 0);
    }

    toggleHood() {
        this.stage.classList.add('glides');
        this.isOpen = !this.isOpen;
        this.stage.classList.toggle('is-open', this.isOpen);
        this.hoodButton.textContent = this.isOpen ? 'Fermer le capot' : 'Ouvrir le capot';
        this.hoodButton.setAttribute('aria-expanded', String(this.isOpen));
        this.resetPose();
    }

    turn(yaw, pitch) {
        this.pose = { yaw: clamp(yaw, -YAW, YAW), pitch: clamp(pitch, ...PITCH) };
        // Une seule écriture par image affichée, même si la souris envoie plus de positions.
        this.frame ??= requestAnimationFrame(() => {
            this.frame = null;
            this.applyPose();
        });
    }

    listenToRotation() {
        const { stage } = this;
        let from = null;
        let turned = false;

        stage.addEventListener('pointerdown', (event) => {
            if (event.button !== 0 || !event.isPrimary) return;
            from = { x: event.clientX, y: event.clientY, ...this.pose };
            turned = false;
        });
        stage.addEventListener('pointermove', (event) => {
            if (!from || !event.isPrimary) return;
            const [dx, dy] = [event.clientX - from.x, event.clientY - from.y];
            if (!turned) {
                if (Math.hypot(dx, dy) < DRAG_START) return;
                // Capturer plus tôt empêcherait de suivre le lien d'un tiroir.
                turned = true;
                stage.setPointerCapture(event.pointerId);
                stage.classList.remove('glides');
                stage.classList.add('is-held');
            }
            this.turn(from.yaw + dx * 0.25, event.pointerType === 'mouse' ? from.pitch - dy * 0.2 : from.pitch);
        });
        const drop = () => {
            from = null;
            stage.classList.remove('is-held');
            stage.classList.add('glides');
        };
        ['pointerup', 'pointercancel'].forEach((name) => stage.addEventListener(name, drop));
        stage.addEventListener('pointerleave', () => { if (!turned) from = null; });
        stage.addEventListener('dragstart', (event) => event.preventDefault());
        // Relâcher après avoir tourné n'est pas un clic sur un tiroir.
        stage.addEventListener('click', (event) => {
            if (turned && event.detail > 0) {
                event.preventDefault();
                event.stopPropagation();
            }
            turned = false;
        }, true);
        stage.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: -8, ArrowRight: 8 }[event.key];
            if (!step || event.altKey || event.ctrlKey || event.metaKey) return;
            event.preventDefault();
            this.turn(this.pose.yaw + step, this.pose.pitch);
        });
    }
}
