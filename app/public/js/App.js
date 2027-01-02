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

        document.addEventListener('click', (event) => {
            const ajudaValor = event.target.closest('[data-action="toggle-valor-info"]');
            if (ajudaValor) {
                this.toggleValorInfo(ajudaValor);
                return;
            }
            if (!event.target.closest('.lancamento-valor-campo')) {
                this.closeValorInfo();
            }
            const abrirLancamento = event.target.closest('[data-action="toggle-lancamento-form"]');
            if (abrirLancamento) {
                const topo = abrirLancamento.closest('[data-lancamentos-topo]');
                const area = topo?.querySelector('[data-lancamento-form]');
                if (area) area.hidden = !area.hidden;
                if (area && !area.hidden) {
                    const painel = topo;
                    const tipoTopo = painel?.querySelector('.historico-filtros [name="tipo_historico"]:checked')?.value || 'conta';
                    const fonteTopo = painel?.querySelector(`.historico-filtros [name="${tipoTopo === 'conta' ? 'fonte_conta_id' : 'fonte_cartao_id'}"]`)?.value || '0';
                    const form = area.querySelector('[data-form^="lancamento-"]');
                    if (form) {
                        const tipo = form.querySelector(`[name="tipo"][value="${tipoTopo}"]`);
                        if (tipo) { tipo.checked = true; tipo.dispatchEvent(new Event('change', { bubbles: true })); }
                        if (fonteTopo !== '0') {
                            const select = form.querySelector(`[name="${tipoTopo === 'conta' ? 'conta_id' : 'cartao_id'}"]`);
                            if (select) select.value = fonteTopo;
                        }
                    }
                }
                if (area?.hidden) {
                    const form = area.querySelector('[data-form^="lancamento-"]');
                    if (form) {
                        form.reset(); form.action = '/lancamentos'; form.dataset.form = 'lancamento-criar';
                        form.querySelector('[name="id"]')?.remove(); form.querySelector('h3')?.remove();
                        const submit = form.querySelector('[type="submit"]'); if (submit) submit.textContent = 'Salvar';
                        const tipo = form.querySelector('[name="tipo"]:checked')?.value || 'conta'; form.dataset.tipo = tipo;
                        form.querySelectorAll('[data-lancamento-tipo]').forEach((item) => { item.hidden = item.dataset.lancamentoTipo !== tipo; });
                    }
                }
                abrirLancamento.textContent = area?.hidden ? 'Novo Lançamento' : 'Cancelar';
                abrirLancamento.setAttribute('aria-expanded', area?.hidden ? 'false' : 'true');
                return;
            }
            const abrir = event.target.closest('[data-action="abrir-area"]');
            if (abrir) {
                this.closeAllMenus();
                this.loadArea(abrir.dataset.url);
                return;
            }
            const toggle = event.target.closest('[data-action="toggle-subcategorias"]');
            if (toggle) {
                this.toggleSubcategorias(toggle);
                return;
            }
            const nova = event.target.closest('[data-action="nova-categoria"]');
            if (nova) {
                this.openCategoriaForm({ action: '/categorias', dataForm: 'categoria-criar', heading: 'Nova categoria', insertBefore: nova.closest('p') });
                return;
            }
            const novaSub = event.target.closest('[data-action="nova-subcategoria"]');
            if (novaSub) {
                this.openCategoriaForm({ action: '/categorias', dataForm: 'categoria-criar', heading: 'Nova subcategoria', parentId: novaSub.dataset.parentId, insertBefore: novaSub.closest('p') });
                return;
            }
            const editar = event.target.closest('[data-action="editar-categoria"]');
            if (editar) {
                this.openCategoriaForm({ action: '/categorias/renomear', dataForm: 'categoria-renomear', heading: 'Editar categoria', id: editar.dataset.id, nome: editar.dataset.nome, insertAfter: editar.closest('.categoria-linha') });
                return;
            }
            const mover = event.target.closest('[data-action="mover-categoria"]');
            if (mover && !mover.disabled) {
                this.moverCategoria(mover.dataset.id, mover.dataset.direcao);
                return;
            }
            const cancelar = event.target.closest('[data-action="cancelar-formulario-categoria"]');
            if (cancelar) {
                const form = cancelar.closest('form');
                if (form) form.remove();
                this.setBotoesNovaCategoriaVisiveis(true);
            }
            const novaConta = event.target.closest('[data-action="nova-conta"]');
            if (novaConta) {
                this.openContaForm({ action: '/contas', dataForm: 'conta-criar', heading: 'Nova conta', insertBefore: novaConta.closest('p') });
                return;
            }
            const moverConta = event.target.closest('[data-action="mover-conta"]');
            if (moverConta && !moverConta.disabled) {
                this.moverConta(moverConta.dataset.id, moverConta.dataset.direcao);
                return;
            }
            const editarConta = event.target.closest('[data-action="editar-conta"]');
            if (editarConta) {
                this.openContaForm({
                    action: '/contas/editar', dataForm: 'conta-editar', heading: 'Editar conta',
                    id: editarConta.dataset.id,
                    apelido: editarConta.dataset.apelido, descricao: editarConta.dataset.descricao,
                    tipo: editarConta.dataset.tipo, dataInicio: editarConta.dataset.dataInicio,
                    status: editarConta.dataset.status,
                    insertAfter: editarConta.closest('.conta-item'),
                });
                return;
            }
            const editarCartao = event.target.closest('[data-action="editar-cartao"]');
            if (editarCartao) {
                this.loadArea('/cartoes/editar?id=' + encodeURIComponent(editarCartao.dataset.id));
                return;
            }
            const incluirCartao = event.target.closest('[data-action="incluir-cartao"]');
            if (incluirCartao) {
                this.loadArea('/cartoes/novo');
                return;
            }
            const cancelarCartao = event.target.closest('[data-action="cancelar-formulario-cartao"]');
            if (cancelarCartao) {
                this.loadArea('/cartoes');
                return;
            }
            const cancelarConta = event.target.closest('[data-action="cancelar-formulario-conta"]');
            if (cancelarConta) {
                const form = cancelarConta.closest('form');
                if (form) form.remove();
                this.setBotoesNovaContaVisiveis(true);
            }
        });

        document.addEventListener('dblclick', (event) => {
            const linha = event.target.closest('tr[data-action="editar-lancamento"]');
            if (!linha) return;
            const topo = linha.closest('.painel')?.querySelector('[data-lancamentos-topo]');
            const botao = topo?.querySelector('[data-action="toggle-lancamento-form"]');
            if (botao && botao.getAttribute('aria-expanded') !== 'true') botao.click();
            const form = topo?.querySelector('[data-form="lancamento-criar"]');
            if (!form) return;
            form.action = '/lancamentos/editar';
            form.dataset.form = 'lancamento-editar';
            let id = form.querySelector('[name="id"]');
            if (!id) { id = document.createElement('input'); id.type = 'hidden'; id.name = 'id'; form.append(id); }
            id.value = linha.dataset.eventoId && linha.dataset.eventoId !== '0' ? linha.dataset.eventoId : linha.dataset.id;
            form.querySelector(`[name="tipo"][value="${linha.dataset.tipo}"]`)?.click();
            const fonte = linha.dataset.tipo === 'conta' ? form.querySelector('[name="conta_id"]') : form.querySelector('[name="cartao_id"]');
            if (fonte) fonte.value = linha.dataset.fonteId;
            if (linha.dataset.tipo === 'conta') form.querySelector(`[name="natureza"][value="${linha.dataset.natureza}"]`)?.click();
            form.querySelector('[name="data"]').value = linha.dataset.data;
            form.querySelector('[name="descricao"]').value = linha.dataset.descricao;
            form.querySelector('[name="valor"]').value = App.formatarCentavos(Number(linha.dataset.valor));
            form.querySelector('[name="parcelas"]').value = linha.dataset.parcelas;
            const semCategoria = form.querySelector('[name="sem_categoria"]');
            if (semCategoria) { semCategoria.checked = linha.dataset.categoria === '0'; semCategoria.dispatchEvent(new Event('change', { bubbles: true })); }
            const categoria = form.querySelector('[name="categoria_id"]');
            if (categoria && linha.dataset.categoria !== '0') {
                categoria.value = linha.dataset.categoriaPai;
                categoria.dispatchEvent(new Event('change', { bubbles: true }));
                const subcategoria = form.querySelector('[name="subcategoria_id"]');
                if (subcategoria && linha.dataset.categoria !== linha.dataset.categoriaPai) subcategoria.value = linha.dataset.categoria;
            }
            const titulo = form.querySelector('h3');
            if (!titulo) form.insertAdjacentHTML('afterbegin', '<h3>Editar Lançamento</h3>');
            const submit = form.querySelector('[type="submit"]'); if (submit) submit.textContent = 'Salvar alterações';
        });

        document.addEventListener('change', (event) => {
            if (event.target.matches('.historico-filtros [name="tipo_historico"]')) {
                const form = event.target.closest('.historico-filtros');
                form?.querySelectorAll('[data-fonte-historico]').forEach((item) => { item.hidden = item.dataset.fonteHistorico !== event.target.value; });
                const modo = form?.querySelector('[data-modo-cartao]');
                if (modo) modo.hidden = event.target.value !== 'cartao';
                return;
            }
            if (event.target.matches('[data-action="toggle-sem-categoria"]')) {
                const form = event.target.closest('form');
                const selects = form?.querySelector('[data-categorias-lancamento]');
                if (selects) selects.hidden = event.target.checked;
                return;
            }
            if (event.target.matches('[data-category-parent]')) {
                if (event.target.matches('[name="filtro_categoria_id"]')) {
                    const form = event.target.closest('.historico-filtros');
                    const wrapper = form?.querySelector('[data-filtro-subcategoria]');
                    const child = form?.querySelector('[name="filtro_subcategoria_id"]');
                    if (wrapper) wrapper.hidden = event.target.value === '0';
                    if (child) { child.value = '0'; child.querySelectorAll('option[data-parent-id]').forEach((option) => { option.hidden = option.dataset.parentId !== event.target.value; }); }
                    return;
                }
                this.atualizarSubcategorias(event.target);
                return;
            }
            if (event.target.matches('input[name="tipo"][value="conta"], input[name="tipo"][value="cartao"]')) {
                const form = event.target.closest('form');
                if (form) form.dataset.tipo = event.target.value;
                form?.querySelectorAll('[data-lancamento-tipo]').forEach((section) => {
                    section.hidden = section.dataset.lancamentoTipo !== event.target.value;
                });
                return;
            }
            if (event.target.matches('[data-ordenar-escopo]')) {
                this.aplicarModoOrdenacao(event.target);
            }
        });

        document.addEventListener('input', (event) => {
            const field = event.target;
            if (field.matches('[data-mask="dinheiro-centavos"]')) {
                this.formatarValorCentavos(field);
                return;
            }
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

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') this.closeValorInfo();
        });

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

    /* --- Área de operação: fragmentos AJAX sem recarregar a página --- */

    csrfToken() {
        return document.querySelector('meta[name="csrf"]')?.content || '';
    },

    areaOperacao() {
        return document.getElementById('area-operacao');
    },

    async loadArea(url) {
        const area = this.areaOperacao();
        if (!area || !url) return;
        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Falha ao carregar (' + response.status + ')');
            this.replaceArea(await response.text());
        } catch (error) {
            this.showAreaError('Não foi possível carregar agora. Tente de novo.');
        }
    },

    // Preserva quais sublistas estavam abertas (e expande o pai recém-criado)
    // e quais checkboxes "Ordenar" estavam ligados.
    replaceArea(html, expandParentId) {
        const area = this.areaOperacao();
        if (!area) return;
        const expandidos = new Set();
        area.querySelectorAll('.subcategorias:not([hidden])').forEach((el) => expandidos.add(el.dataset.subcategoriasFor));
        if (expandParentId) expandidos.add(String(expandParentId));
        const ordenando = new Set();
        area.querySelectorAll('[data-ordenar-escopo]:checked').forEach((cb) => {
            ordenando.add(cb.dataset.ordenarEscopo + '|' + (cb.dataset.parentId || ''));
        });
        area.innerHTML = html;
        // Só uma nível 1 por vez: restaura apenas uma (o pai recém-criado,
        // se houver; senão a última que estava aberta).
        const unicoExpandido = expandParentId ? String(expandParentId) : [...expandidos].pop();
        if (unicoExpandido) {
            const sub = area.querySelector('[data-subcategorias-for="' + CSS.escape(unicoExpandido) + '"]');
            if (sub) {
                sub.hidden = false;
                const toggle = area.querySelector('[data-action="toggle-subcategorias"][data-parent-id="' + CSS.escape(unicoExpandido) + '"]');
                if (toggle) toggle.setAttribute('aria-expanded', 'true');
            }
        }
        ordenando.forEach((chave) => {
            const [escopo, parentId] = chave.split('|');
            const cb = parentId
                ? area.querySelector('[data-ordenar-escopo="' + escopo + '"][data-parent-id="' + CSS.escape(parentId) + '"]')
                : area.querySelector('[data-ordenar-escopo="' + escopo + '"]');
            if (cb) {
                cb.checked = true;
                this.aplicarModoOrdenacao(cb);
            }
        });
        area.scrollIntoView({ block: 'start' });
    },

    // Modo Ordenar (checkbox ao lado do "Nova categoria/subcategoria"):
    // desligado (padrão) só o botão de editar aparece; ligado, o editar
    // some e os ↑/↓ aparecem no mesmo lugar.
    aplicarModoOrdenacao(checkbox) {
        const area = this.areaOperacao();
        if (!area) return;
        let seletor;
        let editarAction;
        let moverAction;
        if (checkbox.dataset.ordenarEscopo === 'contas') {
            seletor = '[data-acoes-escopo="contas"]';
            editarAction = 'editar-conta';
            moverAction = 'mover-conta';
        } else if (checkbox.dataset.ordenarEscopo === 'filhos') {
            seletor = '[data-acoes-escopo="filhos"][data-parent-id="' + CSS.escape(checkbox.dataset.parentId) + '"]';
            editarAction = 'editar-categoria';
            moverAction = 'mover-categoria';
        } else {
            seletor = '[data-acoes-escopo="raiz"]';
            editarAction = 'editar-categoria';
            moverAction = 'mover-categoria';
        }
        area.querySelectorAll(seletor).forEach((acoes) => {
            acoes.querySelectorAll('[data-action="' + editarAction + '"]').forEach((botao) => { botao.hidden = checkbox.checked; });
            acoes.querySelectorAll('[data-action="' + moverAction + '"]').forEach((botao) => { botao.hidden = !checkbox.checked; });
        });
    },

    showAreaError(message) {
        const area = this.areaOperacao();
        if (!area) return;
        const aviso = document.createElement('p');
        aviso.className = 'notice';
        aviso.setAttribute('role', 'alert');
        aviso.textContent = message;
        area.prepend(aviso);
    },

    toggleSubcategorias(button) {
        const container = button.closest('.categoria-item');
        const sub = container?.querySelector('[data-subcategorias-for="' + CSS.escape(button.dataset.parentId) + '"]');
        if (!sub) return;
        const abrindo = sub.hidden;
        if (abrindo) {
            // Só uma nível 1 por vez: fecha as outras sublistas abertas.
            const area = this.areaOperacao();
            area?.querySelectorAll('.subcategorias:not([hidden])').forEach((outra) => {
                if (outra !== sub) {
                    outra.hidden = true;
                    const outroToggle = area.querySelector('[data-action="toggle-subcategorias"][data-parent-id="' + CSS.escape(outra.dataset.subcategoriasFor) + '"]');
                    if (outroToggle) outroToggle.setAttribute('aria-expanded', 'false');
                }
            });
        }
        sub.hidden = !sub.hidden;
        button.setAttribute('aria-expanded', String(!sub.hidden));
    },

    // Com um formulário aberto, os botões "Nova categoria/subcategoria" ficam
    // ocultos (o servidor também os esconde quando devolve um formulário de erro).
    setBotoesNovaCategoriaVisiveis(visivel) {
        const area = this.areaOperacao();
        if (!area) return;
        area.querySelectorAll('[data-action="nova-categoria"], [data-action="nova-subcategoria"]')
            .forEach((botao) => {
                botao.hidden = !visivel;
                // O checkbox "Ordenar" vai junto no mesmo topo.
                const topo = botao.closest('.categorias-topo');
                if (topo) topo.hidden = !visivel;
            });
    },

    // Abre o formulário de nome na própria tela (sem servidor); o salvar
    // vai por fetch e o servidor devolve o painel recarregado.
    openCategoriaForm({ action, dataForm, heading, parentId, id, nome, insertBefore, insertAfter }) {
        const area = this.areaOperacao();
        if (!area) return;
        area.querySelectorAll('form[data-form^="categoria-"]').forEach((form) => form.remove());
        this.setBotoesNovaCategoriaVisiveis(false);

        const form = document.createElement('form');
        form.className = 'categoria-form card';
        form.method = 'post';
        form.action = action;
        form.dataset.form = dataForm;
        form.noValidate = true;

        const csrf = document.createElement('input');
        csrf.type = 'hidden'; csrf.name = '_csrf'; csrf.value = this.csrfToken();
        form.append(csrf);

        if (parentId) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'parent_id'; hidden.value = parentId;
            form.append(hidden);
        }
        if (id) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'id'; hidden.value = id;
            form.append(hidden);
        }

        const title = document.createElement('h3');
        title.textContent = heading;
        form.append(title);

        const field = document.createElement('div');
        field.className = 'field';
        const label = document.createElement('label');
        label.htmlFor = 'categoria-nome'; label.textContent = 'Nome';
        const input = document.createElement('input');
        input.id = 'categoria-nome'; input.name = 'nome'; input.type = 'text';
        input.required = true; input.maxLength = 100;
        input.dataset.validityrule = 'required';
        if (nome) input.value = nome;
        const error = document.createElement('p');
        error.className = 'field-error'; error.id = 'categoria-nomeError'; error.hidden = true;
        field.append(label, input, error);
        form.append(field);

        const actions = document.createElement('div');
        actions.className = 'actions';
        const submit = document.createElement('button');
        submit.type = 'submit'; submit.className = 'btn'; submit.textContent = 'Salvar';
        const cancel = document.createElement('button');
        cancel.type = 'button'; cancel.className = 'btn btn-secondary';
        cancel.dataset.action = 'cancelar-formulario-categoria'; cancel.textContent = 'Cancelar';
        actions.append(submit, cancel);
        form.append(actions);

        if (insertBefore) insertBefore.before(form);
        else if (insertAfter) insertAfter.after(form);
        else area.prepend(form);
        input.focus();
    },

    setBotoesNovaContaVisiveis(visivel) {
        const area = this.areaOperacao();
        if (!area) return;
        area.querySelectorAll('[data-action="nova-conta"]').forEach((botao) => {
            botao.hidden = !visivel;
            const topo = botao.closest('p');
            if (topo) topo.hidden = !visivel;
        });
    },

    // Abre o formulário de conta (criar: apelido/descrição/tipo, ordem
    // automática no servidor; editar: também data de início, saldo
    // anterior e upload de extrato, que tem prioridade sobre os campos
    // manuais). O servidor revalida.
    openContaForm({ action, dataForm, heading, id, apelido, descricao, tipo, dataInicio, status, insertBefore, insertAfter }) {
        const area = this.areaOperacao();
        if (!area) return;
        area.querySelectorAll('form[data-form^="conta-"]').forEach((form) => form.remove());
        this.setBotoesNovaContaVisiveis(false);

        const form = document.createElement('form');
        form.className = 'conta-form card';
        form.method = 'post';
        form.action = action;
        form.enctype = 'multipart/form-data';
        form.dataset.form = dataForm;
        form.noValidate = true;

        const csrf = document.createElement('input');
        csrf.type = 'hidden'; csrf.name = '_csrf'; csrf.value = this.csrfToken();
        form.append(csrf);
        if (id) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'id'; hidden.value = id;
            form.append(hidden);
        }

        const title = document.createElement('h3');
        title.textContent = heading;
        form.append(title);

        const addField = (name, label, inputType, value, options = {}) => {
            const field = document.createElement('div');
            field.className = 'field';
            const labelEl = document.createElement('label');
            labelEl.htmlFor = 'conta-' + name; labelEl.textContent = label;
            let input;
            if (inputType === 'select') {
                input = document.createElement('select');
                input.id = 'conta-' + name; input.name = name;
                [['ContaCorrente', 'Conta Corrente'], ['Investimento', 'Investimento']].forEach(([v, texto]) => {
                    const opt = document.createElement('option');
                    opt.value = v; opt.textContent = texto;
                    if (v === value) opt.selected = true;
                    input.append(opt);
                });
            } else {
                input = document.createElement('input');
                input.id = 'conta-' + name; input.name = name; input.type = inputType;
                if (value) input.value = value;
                if (options.maxLength) input.maxLength = options.maxLength;
                if (options.min !== undefined) input.min = options.min;
                if (options.max !== undefined) input.max = options.max;
                if (options.placeholder) input.placeholder = options.placeholder;
                if (options.required) input.required = true;
                if (options.validityrule) input.dataset.validityrule = options.validityrule;
                if (options.accept) input.accept = options.accept;
            }
            field.append(labelEl, input);
            form.append(field);
            return input;
        };

        addField('apelido', 'Apelido (até 20 caracteres)', 'text', apelido || '', { required: true, maxLength: 20, validityrule: 'required' });
        addField('descricao', 'Descrição (até 100 caracteres)', 'text', descricao || '', { maxLength: 100 });
        addField('tipo', 'Tipo', 'select', tipo || 'ContaCorrente');

        if (id) {
            const nota = document.createElement('p');
            nota.className = 'muted';
            nota.textContent = 'Saldo anterior (opcional): data de início e saldo anterior àquela data. Se enviar um extrato abaixo, a data de início e o saldo anterior serão captados do arquivo.';
            form.append(nota);
            addField('data_inicio', 'Data de início', 'date', dataInicio || '');
            addField('saldo_anterior', 'Saldo anterior à data de início (ex.: 1.234,56)', 'text', '', { placeholder: '1.234,56' });

            if (status) {
                let dadosStatus = null;
                try { dadosStatus = JSON.parse(status); } catch (e) { /* status inválido: não exibe */ }
                if (dadosStatus) {
                    const dataBR = (iso) => {
                        const partes = String(iso).split('-');
                        return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : String(iso);
                    };
                    const statusEl = document.createElement('p');
                    statusEl.className = 'muted';
                    statusEl.textContent = dadosStatus.tem_importacoes
                        ? 'Último registro importado: ' + dataBR(dadosStatus.ultima_data) + '.'
                        : 'Nenhum extrato importado ainda nesta conta.';
                    (dadosStatus.lacunas || []).forEach((lacuna) => {
                        statusEl.appendChild(document.createElement('br'));
                        statusEl.appendChild(document.createTextNode(
                            'Falta período ' + dataBR(lacuna.inicio) + ' a ' + dataBR(lacuna.fim) + '.'));
                    });
                    form.append(statusEl);
                }
            }
            const instrucao = document.createElement('p');
            instrucao.className = 'muted';
            instrucao.textContent = 'Importar extrato: comece pela data mais antiga que deseja controlar (sugerido: máximo de 1 ano). Você pode importar vários extratos, em qualquer ordem — os movimentos são lançados no fluxo de caixa e duplicados são ignorados.';
            form.append(instrucao);
            addField('arquivo', 'Extrato (CSV, TXT, XLSX, OFX ou PDF)', 'file', '', { accept: '.csv,.txt,.xlsx,.ofx,.pdf' });
        }

        const actions = document.createElement('div');
        actions.className = 'actions';
        const submit = document.createElement('button');
        submit.type = 'submit'; submit.className = 'btn'; submit.textContent = 'Salvar';
        const cancel = document.createElement('button');
        cancel.type = 'button'; cancel.className = 'btn btn-secondary';
        cancel.dataset.action = 'cancelar-formulario-conta'; cancel.textContent = 'Cancelar';
        actions.append(submit, cancel);
        form.append(actions);

        if (insertBefore) insertBefore.before(form);
        else if (insertAfter) insertAfter.after(form);
        else area.prepend(form);
        form.querySelector('input[name="apelido"]')?.focus();
    },

    toggleValorInfo(button) {
        const info = document.getElementById(button.getAttribute('aria-controls'));
        if (!info) return;
        const opening = info.hidden;
        info.hidden = !opening;
        button.setAttribute('aria-expanded', opening ? 'true' : 'false');
        if (opening) button.setAttribute('aria-describedby', info.id);
        else button.removeAttribute('aria-describedby');
    },

    closeValorInfo() {
        document.querySelectorAll('[data-action="toggle-valor-info"][aria-expanded="true"]').forEach((button) => {
            const info = document.getElementById(button.getAttribute('aria-controls'));
            if (info) info.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            button.removeAttribute('aria-describedby');
        });
    },

    atualizarSubcategorias(parentSelect) {
        const form = parentSelect.closest('form');
        const childSelect = form?.querySelector('[data-category-child]');
        if (!childSelect) return;
        const parentId = parentSelect.value;
        const options = [...childSelect.querySelectorAll('option[data-parent-id]')];
        options.forEach((option) => { option.hidden = option.dataset.parentId !== parentId; });
        const selecionada = options.find((option) => option.dataset.parentId === parentId);
        const atualValida = options.some((option) => option.dataset.parentId === parentId && option.value === childSelect.value);
        if (!atualValida) childSelect.value = selecionada?.value || '';
    },

    formatarValorCentavos(field) {
        const digitos = field.value.replace(/\D/g, '').slice(0, 18);
        if (digitos === '') {
            field.value = '';
            return;
        }
        const preenchido = digitos.padStart(3, '0');
        const inteiro = preenchido.slice(0, -2).replace(/^0+(?=\d)/, '') || '0';
        const inteiroAgrupado = inteiro.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        field.value = inteiroAgrupado + ',' + preenchido.slice(-2);
        field.setSelectionRange(field.value.length, field.value.length);
    },

    formatarCentavos(valor) {
        return (Math.abs(valor) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },

    async submitAreaForm(form) {
        const parentId = form.querySelector('input[name="parent_id"]')?.value || null;
        try {
            const body = new FormData(form);
            if (form.matches('[data-form^="lancamento-"]')) {
                form.closest('.painel')?.querySelectorAll('.historico-filtros [name]').forEach((field) => {
                    if ((field.type !== 'radio' && field.type !== 'checkbox') || field.checked) body.set(field.name, field.value);
                });
            }
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (!response.ok) throw new Error('Falha ao salvar (' + response.status + ')');
            // O servidor devolve o painel recarregado (com erro inline se falhar).
            this.replaceArea(await response.text(), parentId);
        } catch (error) {
            this.showAreaError('Não foi possível salvar agora. Tente de novo.');
        }
    },

    async submitAreaGetForm(form) {
        try {
            const query = new URLSearchParams(new FormData(form)).toString();
            const url = form.action + (query ? '?' + query : '');
            if (!this.areaOperacao()) {
                window.location.assign(url);
                return;
            }
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Falha ao filtrar (' + response.status + ')');
            this.replaceArea(await response.text());
        } catch (error) {
            this.showAreaError('Não foi possível aplicar os filtros agora. Tente de novo.');
        }
    },

    async moverCategoria(id, direcao) {
        const body = new FormData();
        body.append('_csrf', this.csrfToken());
        body.append('id', id);
        body.append('direcao', direcao);
        try {
            const response = await fetch('/categorias/mover', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (!response.ok) throw new Error('Falha ao mover (' + response.status + ')');
            this.replaceArea(await response.text());
        } catch (error) {
            this.showAreaError('Não foi possível mover agora. Tente de novo.');
        }
    },

    async moverConta(id, direcao) {
        const body = new FormData();
        body.append('_csrf', this.csrfToken());
        body.append('id', id);
        body.append('direcao', direcao);
        try {
            const response = await fetch('/contas/mover', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (!response.ok) throw new Error('Falha ao mover (' + response.status + ')');
            this.replaceArea(await response.text());
        } catch (error) {
            this.showAreaError('Não foi possível mover agora. Tente de novo.');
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

    submitHandlers: {
        'categoria-criar': (form) => App.submitAreaForm(form),
        'categoria-renomear': (form) => App.submitAreaForm(form),
        'conta-criar': (form) => App.submitAreaForm(form),
        'conta-editar': (form) => App.submitAreaForm(form),
        'cartao-criar': (form) => App.submitAreaForm(form),
        'cartao-editar': (form) => App.submitAreaForm(form),
        'importar-extrato': (form) => App.submitAreaForm(form),
        'lancamento-criar': (form) => App.submitAreaForm(form),
        'lancamento-editar': (form) => App.submitAreaForm(form),
        'lancamento-historico-filtros': (form) => App.submitAreaGetForm(form),
    },
};

document.addEventListener('DOMContentLoaded', () => App.init());
