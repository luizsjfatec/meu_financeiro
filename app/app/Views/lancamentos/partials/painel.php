<?php
$old = $old ?? [];
$cartoes = $cartoes ?? [];
$tipo = $old['tipo'] ?? ($cartoes !== [] ? 'cartao' : 'conta');
$data = $old['data'] ?? (new DateTimeImmutable('today'))->format('Y-m-d');
$valorAnterior = \App\Services\Moeda::parse((string)($old['valor'] ?? ''));
$valorVisual = $valorAnterior === null ? '' : substr(\App\Services\Moeda::format(abs($valorAnterior)), 3);
$categorias = $categorias ?? [];
$semCategoria = in_array((string)($old['sem_categoria'] ?? ''), ['1', 'on', 'true'], true);
$categoriaInicialId = (string)($old['categoria_id'] ?? ($categorias[0]['id'] ?? ''));
$categoriaInicial = null;
foreach ($categorias as $categoria) {
    if ((string)$categoria['id'] === $categoriaInicialId) {
        $categoriaInicial = $categoria;
        break;
    }
}
$subcategoriasIniciais = $categoriaInicial['filhos'] ?? [];
$subcategoriaInicialId = (string)($old['subcategoria_id'] ?? ($subcategoriasIniciais[0]['id'] ?? ''));
$descricaoInicial = (string)($old['descricao'] ?? '');
?>
<section class="painel">
    <h2>Novo Lançamento</h2>
    <?php if (!empty($aviso)): ?><p class="notice"><?php echo e($aviso); ?></p><?php endif; ?>
    <?php if (!empty($errors['geral'])): ?><p class="field-error"><?php echo e($errors['geral']); ?></p><?php endif; ?>
    <?php if ($contas === [] && $cartoes === []): ?>
        <p>Cadastre uma conta bancária antes de registrar lançamentos.</p>
        <button type="button" class="btn" data-action="abrir-area" data-url="/contas">Cadastrar conta</button>
    <?php else: ?>
    <form class="lancamento-form" method="post" action="/lancamentos" data-form="lancamento-criar" data-tipo="<?php echo e($tipo); ?>">
        <?php echo \App\Core\View::component('form/csrf'); ?>
        <fieldset class="tipo-lancamento lancamento-registrar">
            <legend>Registrar em</legend>
            <label><input type="radio" name="tipo" value="cartao" <?php echo $tipo === 'cartao' ? 'checked' : ''; ?> <?php echo $cartoes === [] ? 'disabled' : ''; ?>> Cartão</label>
            <label><input type="radio" name="tipo" value="conta" <?php echo $tipo === 'conta' ? 'checked' : ''; ?>> Conta Bancária</label>
        </fieldset>
        <div class="lancamento-natureza" data-lancamento-tipo="conta" <?php echo $tipo === 'cartao' ? 'hidden' : ''; ?>>
            <fieldset class="tipo-lancamento tipo-valor">
                <legend>Tipo</legend>
                <label><input type="radio" name="natureza" value="despesa" <?php echo ($old['natureza'] ?? 'despesa') === 'despesa' ? 'checked' : ''; ?>> Despesa</label>
                <label><input type="radio" name="natureza" value="receita" <?php echo ($old['natureza'] ?? 'despesa') === 'receita' ? 'checked' : ''; ?>> Receita</label>
            </fieldset>
            <?php if (!empty($errors['natureza'])): ?><p class="field-error"><?php echo e($errors['natureza']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-referencia" data-lancamento-tipo="conta" <?php echo $tipo === 'cartao' ? 'hidden' : ''; ?>>
            <?php if ($contas !== []): ?>
            <label for="lancamento-conta">Conta bancária</label>
            <select id="lancamento-conta" name="conta_id">
                <?php foreach ($contas as $conta): ?><option value="<?php echo e((int)$conta['id']); ?>" <?php echo (string)($old['conta_id'] ?? $contas[0]['id']) === (string)$conta['id'] ? 'selected' : ''; ?>><?php echo e($conta['apelido']); ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
            <?php if (!empty($errors['conta_id'])): ?><p class="field-error"><?php echo e($errors['conta_id']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-referencia" data-lancamento-tipo="cartao" <?php echo $tipo === 'cartao' ? '' : 'hidden'; ?>>
            <?php if ($cartoes !== []): ?>
            <label for="lancamento-cartao">Cartão</label>
            <select id="lancamento-cartao" name="cartao_id">
                <?php foreach ($cartoes as $cartao): ?><option value="<?php echo e((int)$cartao['id']); ?>" <?php echo (string)($old['cartao_id'] ?? $cartoes[0]['id']) === (string)$cartao['id'] ? 'selected' : ''; ?>><?php echo e($cartao['descricao']); ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
            <?php if (!empty($errors['cartao_id'])): ?><p class="field-error"><?php echo e($errors['cartao_id']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-data">
            <label for="lancamento-data">Data</label>
            <input id="lancamento-data" name="data" type="date" max="<?php echo e((new DateTimeImmutable('today'))->format('Y-m-d')); ?>" value="<?php echo e($data); ?>" required>
            <?php if (!empty($errors['data'])): ?><p class="field-error"><?php echo e($errors['data']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-valor lancamento-valor-campo">
            <div class="lancamento-valor-cabecalho">
                <label for="lancamento-valor">Valor</label>
                <button type="button" class="lancamento-valor-ajuda-botao" data-action="toggle-valor-info"
                        aria-label="Informações sobre o valor" aria-expanded="false"
                        aria-controls="lancamento-valor-ajuda">?</button>
            </div>
            <div id="lancamento-valor-ajuda" class="lancamento-valor-ajuda" role="tooltip" hidden>
                Digite somente os dígitos; a máscara usa centavos. Cartão é sempre despesa.
            </div>
            <input id="lancamento-valor" name="valor" type="text" inputmode="numeric" autocomplete="off" data-mask="dinheiro-centavos" placeholder="0,00" value="<?php echo e($valorVisual); ?>" required>
            <?php if (!empty($errors['valor'])): ?><p class="field-error"><?php echo e($errors['valor']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-parcelas" data-lancamento-tipo="cartao" <?php echo $tipo === 'cartao' ? '' : 'hidden'; ?>>
            <label for="lancamento-parcelas">Parcelas</label>
            <input id="lancamento-parcelas" name="parcelas" type="number" min="1" max="120" step="1" value="<?php echo e($old['parcelas'] ?? '1'); ?>" required>
            <?php if (!empty($errors['parcelas'])): ?><p class="field-error"><?php echo e($errors['parcelas']); ?></p><?php endif; ?>
        </div>
        <div class="lancamento-descricao">
            <label for="lancamento-descricao">Descrição <small>(opcional, até 30 caracteres)</small></label>
            <input id="lancamento-descricao" name="descricao" type="text" maxlength="30" value="<?php echo e($descricaoInicial); ?>">
            <?php if (!empty($errors['descricao'])): ?><p class="field-error"><?php echo e($errors['descricao']); ?></p><?php endif; ?>
        </div>
        <label class="lancamento-sem-categoria"><input type="checkbox" name="sem_categoria" value="1" data-action="toggle-sem-categoria" <?php echo $semCategoria ? 'checked' : ''; ?>> Sem classificação de categoria</label>
        <div class="lancamento-categorias" data-categorias-lancamento <?php echo $semCategoria ? 'hidden' : ''; ?>>
            <div class="lancamento-categoria-principal">
                <label for="lancamento-categoria">Categoria</label>
                <select id="lancamento-categoria" name="categoria_id" data-category-parent>
                    <?php if ($categorias === []): ?>
                        <option value="">Nenhuma categoria cadastrada</option>
                    <?php else: ?>
                        <?php foreach ($categorias as $categoria): ?>
                            <option value="<?php echo e($categoria['id']); ?>" <?php echo $categoriaInicialId === (string)$categoria['id'] ? 'selected' : ''; ?>><?php echo e($categoria['nome']); ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <?php if (!empty($errors['categoria_id'])): ?><p class="field-error"><?php echo e($errors['categoria_id']); ?></p><?php endif; ?>
            </div>
            <div class="lancamento-subcategoria">
                <label for="lancamento-subcategoria">Subcategoria</label>
                <select id="lancamento-subcategoria" name="subcategoria_id" data-category-child>
                    <option value="">Sem subcategoria</option>
                    <?php foreach ($categorias as $categoria): ?>
                        <?php foreach ($categoria['filhos'] as $subcategoria): ?>
                            <option value="<?php echo e($subcategoria['id']); ?>" data-parent-id="<?php echo e($categoria['id']); ?>" <?php echo $categoriaInicialId === (string)$categoria['id'] && $subcategoriaInicialId === (string)$subcategoria['id'] ? 'selected' : ''; ?> <?php echo $categoriaInicialId !== (string)$categoria['id'] ? 'hidden' : ''; ?>><?php echo e($subcategoria['nome']); ?></option>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['subcategoria_id'])): ?><p class="field-error"><?php echo e($errors['subcategoria_id']); ?></p><?php endif; ?>
            </div>
        </div>
        <div class="actions lancamento-acoes"><button type="submit" class="btn">Salvar</button></div>
    </form>
    <?php endif; ?>
</section>
