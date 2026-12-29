/* meu_financeiro — único JS da aplicação.
 * Listeners delegados (sem on* inline); despacho por data-*.
 * Validação client-side é só UX: o Service valida de novo no servidor.
 * Campos com data-validityrule são validados ao digitar (input) e ao sair
 * do campo (blur) e, no submit, bloqueiam o envio se inválidos — o envio
 * válido segue normal (POST -> renderização do servidor, sem AJAX).
 * Senha nova: ao menos 8 caracteres, minúscula, maiúscula, dígito e
 * símbolo — mesma regra do backend (AuthService::senhaFraca).
 * A confirmação é comparada com o campo de senha do mesmo formulário
 * e é revalidada quando a senha base muda (lógica do rascunho academia).
 */
const App = {
    init() {
        this.initNavigation();

        document.addEventListener('click', (event) => {
            const target = event.target.closest('[data-action="em-breve"]');
            if (target) {
                this.closeAllMenus();
                this.showFakeNotice(target.dataset.label || 'Este acesso');
            }
        });

        document.addEventListener('input', (event) => {
            const field = event.target;
            if (field.dataset && field.dataset.validityrule) {
                this.validateField(field);
                if (field.dataset.validityrule === 'password') {
                    // Senha base mudou: revalida a confirmação se já preenchida.
                    const confirm = this.confirmFieldFor(field);
                    if (confirm && confirm.value !== '') {
                        this.validateField(confirm);
                    }
                }
            }
        });

        document.addEventListener('blur', (event) => {
            const field = event.target;
            if (field.dataset && field.dataset.validityrule) {
                this.validateField(field);
            }
        }, true);

        document.addEventListener('submit', (event) => {
            const form = event.target;
            // Bloqueia o envio se algum campo com data-validityrule estiver inválido.
            const fields = form.querySelectorAll('[data-validityrule]');
            let firstInvalid = null;
            fields.forEach((field) => {
                if (!this.validateField(field) && !firstInvalid) {
                    firstInvalid = field;
                }
            });
            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus();
                return;
            }
            if (form.dataset && form.dataset.form) {
                const handler = this.submitHandlers[form.dataset.form];
                if (handler) {
                    event.preventDefault();
                    handler(form);
                }
            }
        });
    },

    /* --- Navegação (menu mobile + menu desktop) --- */

    initNavigation() {
        const topbar = document.querySelector('.topbar');
        if (!topbar) return;

        document.addEventListener('click', (event) => {
            const toggleMobile = event.target.closest('[data-action="toggle-mobile-menu"]');
            if (toggleMobile) {
                this.toggleMobileMenu(toggleMobile);
                return;
            }
            if (event.target.closest('[data-action="close-mobile-menu"]')) {
                this.closeMobileMenu();
                return;
            }
            const toggleSubmenu = event.target.closest('[data-action="toggle-desktop-submenu"]');
            if (toggleSubmenu) {
                this.toggleDesktopSubmenu(toggleSubmenu);
                return;
            }
            // Clicou fora de um submenu aberto: fecha os submenus.
            if (!event.target.closest('.desktop-nav-item')) {
                this.closeDesktopSubmenus();
            }
            // Clicou num link real do menu mobile: fecha o drawer.
            if (event.target.closest('.mobile-menu-item') && event.target.closest('a')) {
                this.closeMobileMenu();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                this.closeAllMenus();
            }
        });

        // O menu desktop só vale se os 6 itens couberem — inclusive com zoom.
        // Media query decide o mínimo; a checagem abaixo decide o encaixe real.
        this.checkDesktopNavFit();
        window.addEventListener('resize', () => this.checkDesktopNavFit());
        window.addEventListener('load', () => this.checkDesktopNavFit());
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => this.checkDesktopNavFit());
        }
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => this.checkDesktopNavFit()).observe(topbar);
        }
    },

    toggleMobileMenu(button) {
        const menu = document.getElementById('mobile-menu');
        const backdrop = document.querySelector('.mobile-menu-backdrop');
        if (!menu || !backdrop) return;
        const opening = !menu.classList.contains('is-open');
        menu.classList.toggle('is-open', opening);
        backdrop.classList.toggle('is-open', opening);
        document.body.classList.toggle('menu-open', opening);
        button.setAttribute('aria-expanded', opening ? 'true' : 'false');
        button.setAttribute('aria-label', opening ? 'Fechar menu' : 'Abrir menu');
        if (opening) {
            const close = menu.querySelector('.mobile-menu-close');
            if (close) close.focus();
        }
    },

    closeMobileMenu() {
        const menu = document.getElementById('mobile-menu');
        const backdrop = document.querySelector('.mobile-menu-backdrop');
        if (menu) menu.classList.remove('is-open');
        if (backdrop) backdrop.classList.remove('is-open');
        document.body.classList.remove('menu-open');
        const button = document.querySelector('[data-action="toggle-mobile-menu"]');
        if (button) {
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-label', 'Abrir menu');
        }
    },

    toggleDesktopSubmenu(button) {
        const item = button.closest('.desktop-nav-item');
        if (!item) return;
        const opening = button.getAttribute('aria-expanded') !== 'true';
        this.closeDesktopSubmenus();
        if (opening) {
            item.classList.add('is-open');
            button.setAttribute('aria-expanded', 'true');
        }
    },

    closeDesktopSubmenus() {
        document.querySelectorAll('.desktop-nav-item.is-open').forEach((item) => {
            item.classList.remove('is-open');
            const toggle = item.querySelector('[data-action="toggle-desktop-submenu"]');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
    },

    closeAllMenus() {
        this.closeMobileMenu();
        this.closeDesktopSubmenus();
    },

    checkDesktopNavFit() {
        const topbar = document.querySelector('.topbar');
        const nav = topbar?.querySelector('.desktop-nav');
        const start = topbar?.querySelector('.topbar-start');
        if (!topbar || !nav || !start) return;
        // Abaixo do breakpoint o CSS já mostra o menu mobile.
        if (!window.matchMedia('(min-width: 48rem)').matches) {
            topbar.classList.remove('topbar--mobile-forced');
            return;
        }
        // Largura intrínseca fora da tela (sem piscar a troca): o flex
        // encolhe/trunca a saudação, então getBoundingClientRect mentiria.
        const intrinsicWidth = (element) => {
            const clone = element.cloneNode(true);
            clone.style.position = 'absolute';
            clone.style.visibility = 'hidden';
            clone.style.display = 'flex';
            clone.style.width = 'max-content';
            clone.style.pointerEvents = 'none';
            document.body.appendChild(clone);
            const width = clone.scrollWidth;
            clone.remove();
            return width;
        };
        const gap = parseFloat(getComputedStyle(topbar).gap) || 0;
        const needed = intrinsicWidth(start) + gap + intrinsicWidth(nav);
        topbar.classList.toggle('topbar--mobile-forced', needed > topbar.clientWidth + 1);
        if (topbar.classList.contains('topbar--mobile-forced')) {
            this.closeAllMenus();
        }
    },

    showFakeNotice(label) {
        const notice = document.getElementById('aviso-em-breve');
        if (notice) {
            notice.textContent = label + ' ainda é um botão fictício — a tela real entra nas próximas fases.';
            notice.hidden = false;
        }
    },

    confirmFieldFor(passwordField) {
        const form = passwordField.closest('form');
        if (!form) return null;
        return form.querySelector('input[type="password"][data-validityrule="confirmacao"]');
    },

    validateField(field) {
        const validator = this.validators[field.dataset.validityrule];
        const message = validator ? validator(field) : null;
        const errorEl = document.getElementById(field.id + 'Error');
        if (errorEl) {
            errorEl.textContent = message || '';
            errorEl.hidden = !message;
        }
        if (field.dataset.validityrule === 'password') {
            this.updatePasswordHelp(field);
        }
        return !message;
    },

    updatePasswordHelp(field) {
        const help = field.closest('.field')?.querySelector('[data-password-help]');
        if (!help) return;
        const value = field.value;
        const checks = {
            minlength: value.length >= 8,
            minuscula: /[a-z]/.test(value),
            maiuscula: /[A-Z]/.test(value),
            digito: /[0-9]/.test(value),
            simbolo: /[!@#$%^&*(),.?":{}|<>]/.test(value),
        };
        help.querySelectorAll('li[data-check]').forEach((item) => {
            item.classList.toggle('met', Boolean(checks[item.dataset.check]));
        });
    },

    validators: {
        required(field) {
            return field.value.trim() === '' ? 'Preencha este campo.' : null;
        },
        password(field) {
            const value = field.value;
            if (value.length < 8) return 'A senha precisa ter ao menos 8 caracteres.';
            if (!/[a-z]/.test(value)) return 'A senha precisa ter pelo menos uma letra minúscula.';
            if (!/[A-Z]/.test(value)) return 'A senha precisa ter pelo menos uma letra maiúscula.';
            if (!/[0-9]/.test(value)) return 'A senha precisa ter pelo menos um dígito.';
            if (!/[!@#$%^&*(),.?":{}|<>]/.test(value)) return 'A senha precisa ter pelo menos um símbolo (!@#$%^&*(),.?":{}|<>).';
            return null;
        },
        confirmacao(field) {
            if (field.value === '') return 'Confirme a senha.';
            const form = field.closest('form');
            const password = form
                ? form.querySelector('input[type="password"][data-validityrule="password"]')
                : null;
            return password && field.value !== password.value
                ? 'A confirmação não confere com a senha.'
                : null;
        },
    },

    submitHandlers: {},
};

document.addEventListener('DOMContentLoaded', () => App.init());
