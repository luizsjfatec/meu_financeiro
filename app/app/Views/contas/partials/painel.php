<?php
// Fragmento do cadastro de contas (usado no #area-operacao da home via
// AJAX e na página completa /contas).
// Props: contas, errors, old, formulario (null|['acao'=>'criar'|'editar','old'=>array]),
//        importacoes (histórico da conta em edição), aviso, viaAjax (bool)
$rotuloTipo = static fn (string $tipo): string => $tipo === 'Investimento' ? 'Investimento' : 'Conta Corrente';
$formatarData = static fn (?string $data): string => $data !== null ? date('d/m/Y', strtotime($data)) : '—';
?>
<section class="contas-painel" aria-label="Cadastro de contas">
    <?php if ($viaAjax): ?>
        <p><button type="button" class="link-button" data-action="abrir-area" data-url="/home">← Início</button></p>
    <?php else: ?>
        <p><a href="/home">← Início</a></p>
    <?php endif; ?>

    <h2>Contas</h2>
    <p class="muted">O <strong>apelido</strong> (até 20 caracteres) é a referência desta conta nas
        outras telas. A <strong>ordem</strong> é definida automaticamente na inclusão e pode ser
        reorganizada na lista, com o modo <strong>Ordenar</strong>.</p>

    <?php if (!empty($aviso)): ?>
        <p class="notice" role="status"><?php echo e($aviso); ?></p>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <p class="notice" role="alert">
            <?php foreach ($errors as $erro): ?><?php echo e($erro); ?><br><?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($formulario)): ?>
        <?php
        $formOld = $formulario['old'] ?? [];
        $ehCriar = $formulario['acao'] === 'criar';
        ?>
        <form class="conta-form card" method="post"
              action="<?php echo $ehCriar ? '/contas' : '/contas/editar'; ?>"
              enctype="multipart/form-data"
              data-form="<?php echo $ehCriar ? 'conta-criar' : 'conta-editar'; ?>" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php if (!$ehCriar): ?>
                <input type="hidden" name="id" value="<?php echo e((int) ($formOld['id'] ?? 0)); ?>">
            <?php endif; ?>
            <h3><?php echo $ehCriar ? 'Nova conta' : 'Editar conta'; ?></h3>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'apelido', 'label' => 'Apelido (até 20 caracteres)', 'type' => 'text',
                'value' => $formOld['apelido'] ?? '', 'error' => $errors['apelido'] ?? null,
                'required' => true, 'validityrule' => 'required',
            ]); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'descricao', 'label' => 'Descrição (até 100 caracteres)', 'type' => 'text',
                'value' => $formOld['descricao'] ?? '', 'error' => $errors['descricao'] ?? null,
            ]); ?>
            <div class="field">
                <label for="tipo">Tipo</label>
                <select id="tipo" name="tipo" required>
                    <?php foreach (['ContaCorrente' => 'Conta Corrente', 'Investimento' => 'Investimento'] as $valor => $rotulo): ?>
                        <option value="<?php echo e($valor); ?>"<?php echo ($formOld['tipo'] ?? '') === $valor ? ' selected' : ''; ?>>
                            <?php echo e($rotulo); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['tipo'])): ?>
                    <p class="field-error" id="tipoError"><?php echo e($errors['tipo']); ?></p>
                <?php endif; ?>
            </div>
            <?php if (!$ehCriar): ?>
                <fieldset>
                    <legend>Saldo anterior (opcional)</legend>
                    <p class="muted">Data de início e saldo anterior àquela data. Se preferir,
                        envie um extrato abaixo: a data de início e o saldo anterior serão
                        captados do arquivo.</p>
                    <?php echo \App\Core\View::component('form/input', [
                        'name' => 'data_inicio', 'label' => 'Data de início', 'type' => 'date',
                        'value' => $formOld['data_inicio'] ?? '', 'error' => $errors['data_inicio'] ?? null,
                    ]); ?>
                    <?php echo \App\Core\View::component('form/input', [
                        'name' => 'saldo_anterior', 'label' => 'Saldo anterior à data de início (ex.: 1.234,56)', 'type' => 'text',
                        'value' => $formOld['saldo_anterior'] ?? '', 'error' => $errors['saldo_anterior'] ?? null,
                    ]); ?>
                </fieldset>
                <fieldset>
                    <legend>Importar extrato</legend>
                    <p class="muted">Comece pela data mais antiga que deseja controlar
                        (sugerido: máximo de 1 ano). Você pode importar vários extratos,
                        em qualquer ordem — os movimentos são lançados no fluxo de caixa
                        e duplicados são ignorados.</p>
                    <?php if (!empty($statusImportacao)): ?>
                        <p class="muted">
                            <?php if ($statusImportacao['tem_importacoes']): ?>
                                Último registro importado: <?php echo e((new \DateTimeImmutable($statusImportacao['ultima_data']))->format('d/m/Y')); ?>.
                            <?php else: ?>
                                Nenhum extrato importado ainda nesta conta.
                            <?php endif; ?>
                            <?php foreach ($statusImportacao['lacunas'] as $lacuna): ?>
                                <br>Falta período <?php echo e((new \DateTimeImmutable($lacuna['inicio']))->format('d/m/Y')); ?> a <?php echo e((new \DateTimeImmutable($lacuna['fim']))->format('d/m/Y')); ?>.
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>
                    <div class="field">
                        <label for="arquivo">Extrato (CSV, TXT, XLSX, OFX ou PDF)</label>
                        <input type="file" id="arquivo" name="arquivo"
                               accept=".csv,.txt,.xlsx,.ofx,.pdf">
                        <?php if (!empty($errors['arquivo'])): ?>
                            <p class="field-error" id="arquivoError"><?php echo e($errors['arquivo']); ?></p>
                        <?php endif; ?>
                    </div>
                </fieldset>
            <?php endif; ?>
            <div class="actions">
                <button type="submit" class="btn">Salvar</button>
                <button type="button" class="btn btn-secondary" data-action="cancelar-formulario-conta">Cancelar</button>
            </div>
        </form>

        <?php if (!$ehCriar && !empty($importacoes)): ?>
            <h3>Importações desta conta</h3>
            <ul class="contas-lista">
                <?php foreach ($importacoes as $imp): ?>
                    <li>
                        <strong><?php echo e($imp['nome_arquivo']); ?></strong>
                        (<?php echo e($imp['formato_detectado']); ?>) —
                        <?php echo e($formatarData($imp['data_inicial'])); ?> a
                        <?php echo e($formatarData($imp['data_final'])); ?>,
                        <?php echo e((int) $imp['qtd_lancamentos']); ?> lançamento(s)
                        <?php if ((int) $imp['qtd_duplicados'] > 0): ?>
                            , <?php echo e((int) $imp['qtd_duplicados']); ?> duplicado(s) ignorado(s)
                        <?php endif; ?>
                        <?php if ($imp['status'] === 'com_ajuste'): ?>
                            — <em>com ajuste de saldo</em>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>

    <p class="contas-topo"<?php echo !empty($formulario) ? ' hidden' : ''; ?>>
        <button type="button" class="btn btn-secondary" data-action="nova-conta">+ Nova conta</button>
        <label class="ordenar-toggle"><input type="checkbox" data-ordenar-escopo="contas"> Ordenar</label>
    </p>

    <?php if ($contas === []): ?>
        <p class="muted">Nenhuma conta cadastrada ainda. Toque em “+ Nova conta” para começar.</p>
    <?php else: ?>
        <ul class="contas-lista">
            <?php foreach ($contas as $i => $conta): ?>
                <li class="conta-item">
                    <div>
                        <strong><?php echo e($conta['apelido']); ?></strong>
                        · <?php echo e($rotuloTipo($conta['tipo'])); ?>
                        <?php if (!empty($conta['descricao'])): ?> — <?php echo e($conta['descricao']); ?><?php endif; ?>
                        <br>
                        <span class="muted">Saldo: <?php echo e(\App\Services\Moeda::format((int) $conta['saldo_atual_centavos'])); ?></span>
                        <?php if (!empty($conta['data_inicio'])): ?>
                            <span class="muted">· Desde <?php echo e($formatarData($conta['data_inicio'])); ?></span>
                        <?php endif; ?>
                    </div>
                    <span class="conta-acoes" data-acoes-escopo="contas">
                        <button type="button" class="btn-acao btn-acao--icone" data-action="editar-conta"
                                data-id="<?php echo e($conta['id']); ?>"
                                data-apelido="<?php echo e($conta['apelido']); ?>"
                                data-descricao="<?php echo e($conta['descricao'] ?? ''); ?>"
                                data-tipo="<?php echo e($conta['tipo']); ?>"
                                data-data-inicio="<?php echo e($conta['data_inicio'] ?? ''); ?>"
                                <?php if (!empty($statusPorConta[(int) $conta['id']])): ?>data-status="<?php echo htmlspecialchars(json_encode($statusPorConta[(int) $conta['id']]), ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>
                                aria-label="Editar <?php echo e($conta['apelido']); ?>" title="Editar">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn-acao" data-action="mover-conta" hidden
                                data-id="<?php echo e($conta['id']); ?>" data-direcao="cima"
                                <?php echo $i === 0 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($conta['apelido']); ?> para cima">↑</button>
                        <button type="button" class="btn-acao" data-action="mover-conta" hidden
                                data-id="<?php echo e($conta['id']); ?>" data-direcao="baixo"
                                <?php echo $i === count($contas) - 1 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($conta['apelido']); ?> para baixo">↓</button>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
