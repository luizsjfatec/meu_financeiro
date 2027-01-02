<?php
$old = $old ?? [];
$cartoes = $cartoes ?? [];
$tipo = $old['tipo'] ?? 'conta';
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
    <?php $filtros = $filtros ?? []; $historico = $historico ?? []; ?>
    <div class="lancamentos-topo" data-lancamentos-topo>
    <h2>Lançamentos Históricos</h2>
    <form method="get" action="/lancamentos" class="historico-filtros" data-form="lancamento-historico-filtros">
        <div class="historico-linha historico-fonte">
            <fieldset class="tipo-lancamento"><legend>Consultar</legend>
                <label><input type="radio" name="tipo_historico" value="conta" <?php echo ($filtros['tipo'] ?? 'conta') === 'conta' ? 'checked' : ''; ?>> Conta</label>
                <label><input type="radio" name="tipo_historico" value="cartao" <?php echo ($filtros['tipo'] ?? '') === 'cartao' ? 'checked' : ''; ?>> Cartão</label>
            </fieldset>
            <label data-fonte-historico="conta" <?php echo ($filtros['tipo'] ?? 'conta') !== 'conta' ? 'hidden' : ''; ?>>Conta
                <select name="fonte_conta_id"><option value="0">Todos</option><?php foreach ($contas as $conta): ?><option value="<?php echo (int)$conta['id']; ?>" <?php echo (int)($filtros['conta_id'] ?? 0) === (int)$conta['id'] ? 'selected' : ''; ?>><?php echo e($conta['apelido']); ?></option><?php endforeach; ?></select>
            </label>
            <label data-fonte-historico="cartao" <?php echo ($filtros['tipo'] ?? 'conta') !== 'cartao' ? 'hidden' : ''; ?>>Cartão
                <select name="fonte_cartao_id"><option value="0">Todos</option><?php foreach ($cartoes as $cartao): ?><option value="<?php echo (int)$cartao['id']; ?>" <?php echo (int)($filtros['cartao_id'] ?? 0) === (int)$cartao['id'] ? 'selected' : ''; ?>><?php echo e($cartao['descricao']); ?></option><?php endforeach; ?></select>
            </label>
            <fieldset class="tipo-lancamento historico-modo-cartao" data-modo-cartao <?php echo ($filtros['tipo'] ?? 'conta') !== 'cartao' ? 'hidden' : ''; ?>><legend>Data do cartão</legend>
            <label><input type="radio" name="cartao_modo" value="registro" <?php echo ($filtros['cartao_modo'] ?? 'registro') === 'registro' ? 'checked' : ''; ?>> Registro</label>
            <label><input type="radio" name="cartao_modo" value="vencimento" <?php echo ($filtros['cartao_modo'] ?? '') === 'vencimento' ? 'checked' : ''; ?>> Vencimento</label>
            </fieldset>
        </div>
        <div class="historico-linha historico-periodo-linha">
            <div class="historico-periodo"><label>De <input type="date" name="inicio" value="<?php echo e($filtros['inicio'] ?? ''); ?>"></label><label>Até <input type="date" name="fim" value="<?php echo e($filtros['fim'] ?? ''); ?>"></label></div>
            <fieldset class="tipo-lancamento historico-ordem"><legend>Ordem</legend><label><input type="radio" name="ordem" value="crescente" <?php echo ($filtros['ordem'] ?? '') === 'crescente' ? 'checked' : ''; ?>> Crescente</label><label><input type="radio" name="ordem" value="decrescente" <?php echo ($filtros['ordem'] ?? '') === 'decrescente' ? 'checked' : ''; ?>> Decrescente</label></fieldset>
        </div>
        <div class="historico-linha historico-categorias-linha">
            <label>Categoria pai <select name="filtro_categoria_id" data-category-parent><option value="0">Selecione para filtrar</option><?php foreach ($categorias as $cat): ?><option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)($filtros['categoria_id'] ?? 0) === (int)$cat['id'] ? 'selected' : ''; ?>><?php echo e($cat['nome']); ?></option><?php endforeach; ?></select></label>
            <label data-filtro-subcategoria <?php echo (int)($filtros['categoria_id'] ?? 0) < 1 ? 'hidden' : ''; ?>>Subcategoria <select name="filtro_subcategoria_id" data-category-child><option value="0">Todas</option><?php foreach ($categorias as $cat): foreach ($cat['filhos'] as $sub): ?><option value="<?php echo (int)$sub['id']; ?>" data-parent-id="<?php echo (int)$cat['id']; ?>" <?php echo (int)($filtros['subcategoria_id'] ?? 0) === (int)$sub['id'] ? 'selected' : ''; ?> <?php echo (int)($filtros['categoria_id'] ?? 0) !== (int)$cat['id'] ? 'hidden' : ''; ?>><?php echo e($sub['nome']); ?></option><?php endforeach; endforeach; ?></select></label>
        </div>
        <fieldset class="tipo-lancamento historico-exibicao"><legend>Tipo de listagem</legend><?php foreach (['diaria'=>'Listagem diária','valor'=>'Resumo mensal','categoria'=>'Resumo por categoria','subcategoria'=>'Resumo por subcategoria'] as $v=>$label): ?><label><input type="radio" name="visualizacao" value="<?php echo $v; ?>" <?php echo ($filtros['visualizacao'] ?? 'diaria') === $v ? 'checked' : ''; ?>> <?php echo $label; ?></label><?php endforeach; ?></fieldset>
        <div class="historico-acoes"><button class="btn" type="submit">Aplicar filtros</button><button type="button" class="btn" data-action="toggle-lancamento-form" aria-expanded="false">Novo Lançamento</button></div>
    </form>
    <?php if (!empty($aviso)): ?><p class="notice"><?php echo e($aviso); ?></p><?php endif; ?>
    <?php if (!empty($errors['geral'])): ?><p class="field-error"><?php echo e($errors['geral']); ?></p><?php endif; ?>
    <div data-lancamento-form hidden>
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
    </div>
    </div>
    <?php if (($filtros['visualizacao'] ?? 'diaria') === 'diaria'): ?>
        <div class="table-responsive"><table class="table w-auto m-auto"><thead><tr><?php if (($filtros['tipo'] ?? 'conta') === 'conta'): ?><th>Data</th><th>Descrição</th><th>Categoria</th><th>Subcategoria</th><th class="alinhado-direita">Receita</th><th class="alinhado-direita">Despesa</th><th class="alinhado-direita">Saldo</th><?php elseif (($filtros['cartao_modo'] ?? '') === 'vencimento'): ?><th>Vencimento</th><th>Registro</th><th>Observação</th><th>Categoria</th><th>Subcategoria</th><th>Parcela</th><th class="alinhado-direita">Valor</th><?php else: ?><th>Data</th><th>Observação</th><th>Categoria</th><th>Subcategoria</th><th class="alinhado-direita">Valor total</th><th>Parcelas</th><th class="alinhado-direita">Média</th><th>1ª prevista</th><th>Última prevista</th><?php endif; ?></tr></thead><tbody>
        <?php $saldo = 0; foreach ($historico as $linha): $saldo += (int)$linha['valor_centavos']; ?><tr data-action="editar-lancamento" data-id="<?php echo (int)$linha['id']; ?>" data-evento-id="<?php echo (int)($linha['evento_id'] ?? 0); ?>" data-tipo="<?php echo ($filtros['tipo'] ?? '') === 'cartao' ? 'cartao' : 'conta'; ?>" data-fonte-id="<?php echo (int)$linha['fonte_id']; ?>" data-data="<?php echo e($linha['data_registro'] ?? $linha['data']); ?>" data-descricao="<?php echo e($linha['descricao'] ?? ''); ?>" data-valor="<?php echo abs((int)($linha['valor_total'] ?? $linha['valor_centavos'])); ?>" data-natureza="<?php echo (int)$linha['valor_centavos'] > 0 ? 'receita' : 'despesa'; ?>" data-parcelas="<?php echo (int)($linha['parcelas'] ?? 1); ?>" data-categoria="<?php echo (int)($linha['categoria_id'] ?? 0); ?>" data-categoria-pai="<?php echo (int)($linha['parent_id'] ?? $linha['categoria_id'] ?? 0); ?>" tabindex="0">
            <?php if (($filtros['tipo'] ?? 'conta') === 'conta'): ?><td><?php echo e($linha['data']); ?></td><td><?php echo e($linha['descricao']); ?></td><td><?php echo e($linha['categoria_pai'] ?? ($linha['parent_id'] === null ? ($linha['categoria_nome'] ?? '—') : '—')); ?></td><td><?php echo e(($linha['parent_id'] ?? null) !== null ? ($linha['categoria_nome'] ?? '—') : '—'); ?></td><td class="alinhado-direita"><?php echo (int)$linha['valor_centavos'] > 0 ? e(\App\Services\Moeda::formatNumero((int)$linha['valor_centavos'])) : '—'; ?></td><td class="alinhado-direita"><?php echo (int)$linha['valor_centavos'] < 0 ? e(\App\Services\Moeda::formatNumero(abs((int)$linha['valor_centavos']))) : '—'; ?></td><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero((int)($linha['saldo_acumulado'] ?? $saldo))); ?></td>
            <?php elseif (($filtros['cartao_modo'] ?? '') === 'vencimento'): ?><td><?php echo e($linha['data']); ?></td><td><?php echo e($linha['data_registro']); ?></td><td><?php echo e($linha['descricao']); ?></td><td><?php echo e($linha['categoria_pai'] ?? ($linha['parent_id'] === null ? ($linha['categoria_nome'] ?? '—') : '—')); ?></td><td><?php echo e(($linha['parent_id'] ?? null) !== null ? ($linha['categoria_nome'] ?? '—') : '—'); ?></td><td><?php echo (int)$linha['numero_parcela']; ?> / <?php echo (int)$linha['parcelas']; ?></td><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero(abs((int)$linha['valor_centavos']))); ?></td>
            <?php else: ?><td><?php echo e($linha['data']); ?></td><td><?php echo e($linha['descricao'] ?? ''); ?></td><td><?php echo e($linha['categoria_pai'] ?? ($linha['parent_id'] === null ? ($linha['categoria_nome'] ?? '—') : '—')); ?></td><td><?php echo e(($linha['parent_id'] ?? null) !== null ? ($linha['categoria_nome'] ?? '—') : '—'); ?></td><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero(abs((int)$linha['valor_centavos']))); ?></td><td><?php echo (int)$linha['parcelas']; ?></td><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero(intdiv(abs((int)$linha['valor_centavos']), max(1,(int)$linha['parcelas'])))); ?></td><td><?php echo e($linha['primeira'] ?? ''); ?></td><td><?php echo e($linha['ultima'] ?? ''); ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
    <?php else: $meses=$meses??array_unique(array_map(static fn($r)=>substr((string)$r['data'],0,7),$historico)); ?><div class="table-responsive"><table class="table w-auto m-auto"><thead><tr><th><?php echo ($filtros['visualizacao'] ?? '') === 'valor' ? 'Mês' : 'Categoria / Subcategoria'; ?></th><?php if (($filtros['visualizacao'] ?? '') !== 'valor'): foreach($meses as $mes): ?><th class="alinhado-direita"><?php echo e($mes); ?></th><?php endforeach; endif; ?></tr></thead><tbody><?php if (($filtros['visualizacao'] ?? '') === 'valor'): foreach($meses as $mes): $doMes=array_filter($historico,static fn($r)=>substr((string)$r['data'],0,7)===$mes);$receita=array_sum(array_map(static fn($r)=>max(0,(int)$r['valor_centavos']),$doMes));$despesa=array_sum(array_map(static fn($r)=>max(0,-(int)$r['valor_centavos']),$doMes)); ?><tr><th><?php echo e($mes); ?></th><?php if(($filtros['tipo']??'conta')==='conta'): ?><td class="alinhado-direita">Receitas <?php echo e(\App\Services\Moeda::formatNumero($receita)); ?> · Despesas <?php echo e(\App\Services\Moeda::formatNumero($despesa)); ?> · Diferença <?php echo e(\App\Services\Moeda::formatNumero($receita-$despesa)); ?> · Saldo previsto <?php echo e(\App\Services\Moeda::formatNumero($saldos[$mes]??0)); ?></td><?php else: ?><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero($despesa)); ?></td><?php endif; ?></tr><?php endforeach; else: $grupos=[];foreach($historico as $r){$nome=($filtros['visualizacao']??'')==='categoria' ? ($r['categoria_pai']??$r['categoria_nome']??'Sem categoria') : (($r['categoria_pai']??'Sem categoria').' / '.($r['categoria_nome']??'Sem subcategoria'));$mes=substr((string)$r['data'],0,7);$grupos[$nome][$mes]=($grupos[$nome][$mes]??0)+abs((int)$r['valor_centavos']);}foreach($grupos as $nome=>$totais): ?><tr><th><?php echo e($nome); ?></th><?php foreach($meses as $mes): ?><td class="alinhado-direita"><?php echo e(\App\Services\Moeda::formatNumero($totais[$mes]??0)); ?></td><?php endforeach; ?></tr><?php endforeach;endif; ?></tbody></table></div><?php endif; ?>

</section>
