<?php
// Props: cartoes, contas (id+apelido), errors, old, formulario, aviso, viaAjax (bool).
// Estado inicial (formulario nulo): sem formulário — só o botão
// "incluir Cartão" e a lista. Com formulario, o form aparece: acao=criar
// (cadastro, botões Cadastrar cartão/Cancelar) ou acao=editar (mesmo
// formulário preenchido com os dados do cartão, botões Salvar/Cancelar).
// Sem old (acesso inicial), a primeira conta fica pré-selecionada; com
// old, usa exatamente o valor enviado — mesmo inválido (0/inexistente),
// para o erro "Selecione uma conta." não vir acompanhado de seleção.
$emEdicao = ($formulario['acao'] ?? '') === 'editar';
if ($formulario !== null) {
    $old = $formulario['old'];
}
$selecionadaId = array_key_exists('conta_id', $old)
    ? (int) $old['conta_id']
    : ($contas !== [] ? (int) $contas[0]['id'] : 0);
?>
<h1>Cartões</h1>
<?php if ($viaAjax): ?>
    <button type="button" class="btn" data-action="abrir-area" data-url="/home">← Início</button>
<?php else: ?>
    <a class="btn" href="/home">← Início</a>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <p class="notice" role="alert">Revise os campos abaixo.</p>
<?php endif; ?>

<?php if ($contas === []): ?>
    <p class="notice">Cadastre uma conta bancária antes de cadastrar um cartão.</p>
    <?php if ($viaAjax): ?>
        <button type="button" class="btn" data-action="abrir-area" data-url="/contas">Ir para Contas</button>
    <?php else: ?>
        <a class="btn" href="/contas">Ir para Contas</a>
    <?php endif; ?>
<?php elseif ($formulario === null): ?>
    <button type="button" class="btn" data-action="incluir-cartao">incluir Cartão</button>
<?php else: ?>
    <form class="cartao-form card" method="post" action="<?php echo $emEdicao ? '/cartoes/editar' : '/cartoes'; ?>"
          data-form="<?php echo $emEdicao ? 'cartao-editar' : 'cartao-criar'; ?>" novalidate>
        <?php echo \App\Core\View::component('form/csrf'); ?>
        <?php if ($emEdicao): ?>
            <input type="hidden" name="id" value="<?php echo e((int) $old['id']); ?>">
        <?php endif; ?>

        <?php echo \App\Core\View::component('form/input', [
            'name' => 'descricao',
            'label' => 'Descrição',
            'type' => 'text',
            'value' => $old['descricao'] ?? '',
            'error' => $errors['descricao'] ?? null,
            'required' => true,
            'maxlength' => 20,
        ]); ?>

        <div class="field">
            <label for="dia_fechamento">dia de fechamento</label>
            <input id="dia_fechamento" name="dia_fechamento" type="number" min="1" max="31" step="1"
                   value="<?php echo e($old['dia_fechamento'] ?? ''); ?>" required>
            <?php if (!empty($errors['dia_fechamento'])): ?>
                <p class="field-error" id="dia_fechamentoError"><?php echo e($errors['dia_fechamento']); ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="dia_pagto">dia de pagto</label>
            <input id="dia_pagto" name="dia_pagto" type="number" min="1" max="31" step="1"
                   value="<?php echo e($old['dia_pagto'] ?? ''); ?>" required>
            <?php if (!empty($errors['dia_pagto'])): ?>
                <p class="field-error" id="dia_pagtoError"><?php echo e($errors['dia_pagto']); ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="conta_id">conta para débito de fatura</label>
            <select id="conta_id" name="conta_id" required>
                <?php foreach ($contas as $conta): ?>
                    <option value="<?php echo e((int) $conta['id']); ?>"<?php echo $selecionadaId === (int) $conta['id'] ? ' selected' : ''; ?>><?php echo e($conta['apelido']); ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['conta_id'])): ?>
                <p class="field-error" id="conta_idError"><?php echo e($errors['conta_id']); ?></p>
            <?php endif; ?>
        </div>

        <div class="actions">
            <?php if ($emEdicao): ?>
                <button type="submit" class="btn">Salvar</button>
                <button type="button" class="btn btn-secondary" data-action="cancelar-formulario-cartao">Cancelar</button>
            <?php else: ?>
                <button type="submit" class="btn">Cadastrar cartão</button>
                <button type="button" class="btn btn-secondary" data-action="cancelar-formulario-cartao">Cancelar</button>
            <?php endif; ?>
        </div>
    </form>
<?php endif; ?>

<?php if ($cartoes !== []): ?>
    <ul class="cartoes-lista">
        <?php foreach ($cartoes as $cartao): ?>
            <li class="cartao-item">
                <div>
                    <button type="button" class="link-button" data-action="editar-cartao"
                            data-id="<?php echo e((int) $cartao['id']); ?>"><?php echo e($cartao['descricao']); ?></button>
                    <span class="muted">
                        Fechamento: <?php echo e((int) $cartao['dia_fechamento']); ?> •
                        Pagto: <?php echo e((int) $cartao['dia_pagto']); ?> •
                        Débito: <?php echo e($cartao['conta_apelido']); ?>
                    </span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
