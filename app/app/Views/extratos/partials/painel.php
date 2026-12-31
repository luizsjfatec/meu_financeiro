<?php
// Fragmento da tela de importar extrato (usado no #area-operacao da home
// via AJAX e na página completa /importar-extrato).
// Props: contas (list<array{id:int, apelido:string}>), errors, old,
//        aviso, viaAjax (bool), statusPorConta (map id => status de importação)
// A listbox mostra apenas id + apelido: nenhum outro dado da conta.
?>
<section class="importar-extrato-painel" aria-label="Importar extrato">
    <?php if ($viaAjax): ?>
        <p><button type="button" class="link-button" data-action="abrir-area" data-url="/home">← Início</button></p>
    <?php else: ?>
        <p><a href="/home">← Início</a></p>
    <?php endif; ?>

    <h2>Importar extrato</h2>

    <?php if (!empty($aviso)): ?>
        <p class="notice" role="status"><?php echo e($aviso); ?></p>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <p class="notice" role="alert">
            <?php foreach ($errors as $erro): ?><?php echo e($erro); ?><br><?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if ($contas === []): ?>
        <p class="muted">Nenhuma conta cadastrada ainda. Cadastre uma conta para importar extratos.</p>
        <?php if ($viaAjax): ?>
            <p><button type="button" class="btn" data-action="abrir-area" data-url="/contas">Cadastrar conta</button></p>
        <?php else: ?>
            <p><a class="btn" href="/contas">Cadastrar conta</a></p>
        <?php endif; ?>
    <?php else: ?>
        <?php
        // Sem old (acesso inicial), a primeira conta fica pré-selecionada.
        // Com old, usa exatamente o valor enviado — mesmo inválido (0/inexistente),
        // para o erro "Selecione uma conta." não vir acompanhado de seleção.
        $selecionadaId = array_key_exists('conta_id', $old)
            ? (int) $old['conta_id']
            : (int) $contas[0]['id'];
        ?>
        <form class="importar-extrato-form card" method="post"
              action="/importar-extrato"
              enctype="multipart/form-data"
              data-form="importar-extrato" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <div class="field">
                <label for="conta_id">Conta</label>
                <select id="conta_id" name="conta_id" required>
                    <option value="">Selecione a conta</option>
                    <?php foreach ($contas as $conta): ?>
                        <option value="<?php echo e((int) $conta['id']); ?>"<?php echo $selecionadaId === (int) $conta['id'] ? ' selected' : ''; ?>><?php echo e($conta['apelido']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['conta_id'])): ?>
                    <p class="field-error" id="conta_idError"><?php echo e($errors['conta_id']); ?></p>
                <?php endif; ?>
            </div>
            <?php $status = $statusPorConta[$selecionadaId] ?? null; ?>
            <?php if ($status !== null): ?>
                <p class="muted">
                    <?php if ($status['tem_importacoes']): ?>
                        Último registro importado: <?php echo e((new \DateTimeImmutable($status['ultima_data']))->format('d/m/Y')); ?>.
                    <?php else: ?>
                        Nenhum extrato importado ainda nesta conta.
                    <?php endif; ?>
                    <?php foreach ($status['lacunas'] as $lacuna): ?>
                        <br>Falta período <?php echo e((new \DateTimeImmutable($lacuna['inicio']))->format('d/m/Y')); ?> a <?php echo e((new \DateTimeImmutable($lacuna['fim']))->format('d/m/Y')); ?>.
                    <?php endforeach; ?>
                </p>
            <?php endif; ?>
            <p class="muted">Comece pela data mais antiga que deseja controlar
                (sugerido: máximo de 1 ano). Você pode importar vários extratos,
                em qualquer ordem — os movimentos são lançados no fluxo de caixa
                e duplicados são ignorados.</p>
            <div class="field">
                <label for="arquivo">Extrato (CSV, TXT, XLSX, OFX ou PDF)</label>
                <input type="file" id="arquivo" name="arquivo"
                       accept=".csv,.txt,.xlsx,.ofx,.pdf">
                <?php if (!empty($errors['arquivo'])): ?>
                    <p class="field-error" id="arquivoError"><?php echo e($errors['arquivo']); ?></p>
                <?php endif; ?>
            </div>
            <div class="actions">
                <button type="submit" class="btn">Importar extrato</button>
            </div>
        </form>
    <?php endif; ?>
</section>
