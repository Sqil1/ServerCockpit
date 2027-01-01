// La courbe du processeur : cinq minutes, gardées dans la page seulement. Rien n'est enregistré.
const WINDOW = 300;
const WIDTH = 230;
const HEIGHT = 54;
// Une mesure est une moyenne depuis la précédente, 60 secondes au plus. Au-delà, personne n'a regardé : la ligne s'arrête.
const MAX_GAP = 65;

const minutes = (seconds) => {
    if (seconds < 60) return `${seconds} secondes`;
    const count = Math.floor(seconds / 60);
    return count === 1 ? '1 minute' : `${count} minutes`;
};

export default class Curve {
    constructor() {
        this.box = document.getElementById('cpu-curve');
        this.text = document.getElementById('curve-text');
        this.line = this.box.querySelector('.curve-line');
        this.area = this.box.querySelector('.curve-area');
        this.points = [];
    }

    add(value) {
        // performance.now() avance toujours, même si l'heure de l'ordinateur change.
        const now = performance.now() / 1000;
        this.start ??= now;
        this.points.push({ at: now, value });
        this.points = this.points.filter(({ at }) => now - at <= WINDOW);
        this.draw(now);
    }

    draw(now) {
        const peak = Math.max(...this.points.map(({ value }) => value));
        // Une échelle fixe, sauf si le pic ne tient pas : un petit mouvement ne doit pas paraître énorme.
        const top = peak > 65 ? 100 : 65;
        const x = (at) => Math.max(0, WIDTH * (1 - (now - at) / WINDOW)).toFixed(1);
        const y = (value) => (HEIGHT - 2 - (value / top) * (HEIGHT - 4)).toFixed(1);

        const runs = [];
        this.points.forEach((point, i) => {
            if (i === 0 || point.at - this.points[i - 1].at > MAX_GAP) runs.push([]);
            runs.at(-1).push(`${x(point.at)} ${y(point.value)}`);
        });
        this.line.setAttribute('d', runs.map((run) => `M${run.join('L')}`).join(''));
        this.area.setAttribute('d', runs.map((run) => `M${run[0].split(' ')[0]} ${HEIGHT}L${run.join('L')}L${run.at(-1).split(' ')[0]} ${HEIGHT}Z`).join(''));
        this.box.hidden = false;

        const age = Math.round(now - this.start);
        const peakText = `pic à ${Math.round(peak)} %`;
        if (age >= WINDOW - 5) this.text.textContent = `5 minutes, ${peakText}`;
        else if (age < 20) this.text.textContent = 'La courbe se remplit : gardez la page ouverte.';
        else this.text.textContent = `La courbe se remplit : ${minutes(age)} sur 5, ${peakText}`;
    }
}
