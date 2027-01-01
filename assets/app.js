// Chargé sur toutes les pages. Aucun script ni gestionnaire n'est écrit dans les gabarits.
import '@fortawesome/fontawesome-free/css/fontawesome.css';
import '@fortawesome/fontawesome-free/css/solid.css';
import './styles/app.scss';

const LOADING_TEXT = 'Chargement...';

function initPasswordToggle() {
    const button = document.querySelector('[data-action="toggle-password"]');
    const field = document.getElementById('password');
    if (!button || !field) return;

    button.hidden = false;
    button.addEventListener('click', () => {
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        button.textContent = show ? 'Masquer' : 'Afficher';
        button.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    });
}

function initLoginForm() {
    const form = document.getElementById('login-form');
    if (!form) return;

    form.addEventListener('submit', () => {
        document.getElementById('login-btn').hidden = true;
        document.getElementById('loading').hidden = false;
    });
}

// Évite un double envoi : le bouton attend trois secondes.
function initOtherForms() {
    document.querySelectorAll('form:not(#login-form)').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('button[type="submit"]');
            if (!button || button.disabled) return;

            const content = [...button.childNodes];
            button.disabled = true;
            button.replaceChildren(LOADING_TEXT);
            setTimeout(() => {
                button.disabled = false;
                button.replaceChildren(...content);
            }, 3000);
        });
    });
}

// « defer » : la page est déjà lue quand ce script démarre.
initPasswordToggle();
initLoginForm();
initOtherForms();
