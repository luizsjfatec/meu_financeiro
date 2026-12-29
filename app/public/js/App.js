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
        document.addEventListener('click', (event) => {
            const target = event.target.closest('[data-action="em-breve"]');
            if (target) {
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
