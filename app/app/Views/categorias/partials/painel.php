<?php
// Fragmento do cadastro de categorias (usado no #area-operacao da home
// via AJAX e na página completa /categorias).
// Props: arvore, errors, old, formulario (null|['acao'=>'criar'|'renomear','old'=>array]), viaAjax (bool)

$nomeDoPai = static function (int $parentId) use ($arvore): string {
    foreach ($arvore as $pai) {
        if ($pai['id'] === $parentId) {
            return $pai['nome'];
        }
    }
    return '';
};
?>
<section class="categorias-painel" aria-label="Cadastro de categorias">
    <?php if ($viaAjax): ?>
        <p><button type="button" class="link-button" data-action="abrir-area" data-url="/home">← Início</button></p>
    <?php else: ?>
        <p><a href="/home">← Início</a></p>
    <?php endif; ?>

    <h2>Categorias</h2>
    <p class="muted">Dois níveis, só as suas. O código <strong>01</strong>, <strong>02</strong>… é a ordem
        de apresentação (subcategorias: <strong>01.01</strong>, <strong>01.02</strong>…) — reorganizar a
        lista não altera os lançamentos já registrados.</p>

    <?php if (!empty($errors)): ?>
        <p class="notice" role="alert">
            <?php foreach ($errors as $erro): ?><?php echo e($erro); ?><br><?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($formulario)): ?>
        <?php
        $formOld = $formulario['old'] ?? [];
        $ehCriar = $formulario['acao'] === 'criar';
        $formParentId = $ehCriar ? ($formOld['parent_id'] ?? null) : null;
        ?>
        <form class="categoria-form card" method="post"
              action="<?php echo $ehCriar ? '/categorias' : '/categorias/renomear'; ?>"
              data-form="<?php echo $ehCriar ? 'categoria-criar' : 'categoria-renomear'; ?>" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php if ($ehCriar && $formParentId !== null && $formParentId !== ''): ?>
                <input type="hidden" name="parent_id" value="<?php echo e((int) $formParentId); ?>">
            <?php endif; ?>
            <?php if (!$ehCriar): ?>
                <input type="hidden" name="id" value="<?php echo e((int) ($formOld['id'] ?? 0)); ?>">
            <?php endif; ?>
            <h3><?php echo $ehCriar
                ? ($formParentId !== null && $formParentId !== '' ? 'Nova subcategoria de ' . e($nomeDoPai((int) $formParentId)) : 'Nova categoria')
                : 'Editar categoria'; ?></h3>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'nome', 'label' => 'Nome', 'type' => 'text',
                'value' => $formOld['nome'] ?? '',
                'error' => $errors['nome'] ?? null,
                'required' => true, 'validityrule' => 'required',
            ]); ?>
            <div class="actions">
                <button type="submit" class="btn">Salvar</button>
                <button type="button" class="btn btn-secondary" data-action="cancelar-formulario-categoria">Cancelar</button>
            </div>
        </form>
    <?php endif; ?>

    <p class="categorias-topo"<?php echo !empty($formulario) ? ' hidden' : ''; ?>>
        <button type="button" class="btn btn-secondary" data-action="nova-categoria"<?php echo !empty($formulario) ? ' hidden' : ''; ?>>+ Nova categoria</button>
        <label class="ordenar-toggle"><input type="checkbox" data-ordenar-escopo="raiz"> Ordenar</label>
    </p>

    <?php if ($arvore === []): ?>
        <p class="muted">Nenhuma categoria cadastrada ainda. Toque em “+ Nova categoria” para começar.</p>
    <?php else: ?>
        <ul class="categorias-lista">
            <?php foreach ($arvore as $i => $pai): ?>
                <li class="categoria-item" data-categoria-id="<?php echo e($pai['id']); ?>">
                    <div class="categoria-linha">
                        <button type="button" class="categoria-toggle" data-action="toggle-subcategorias"
                                data-parent-id="<?php echo e($pai['id']); ?>" aria-expanded="false">
                            <span class="categoria-codigo"><?php echo e($pai['codigo']); ?></span>
                            <span class="categoria-nome"><?php echo e($pai['nome']); ?></span>
                            <span class="chevron" aria-hidden="true">▾</span>
                        </button>
                        <span class="categoria-acoes" data-acoes-escopo="raiz">
                            <button type="button" class="btn-acao btn-acao--icone" data-action="editar-categoria"
                                    data-id="<?php echo e($pai['id']); ?>" data-nome="<?php echo e($pai['nome']); ?>"
                                    aria-label="Editar <?php echo e($pai['nome']); ?>" title="Editar"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>
                            <button type="button" class="btn-acao" data-action="mover-categoria" hidden
                                    data-id="<?php echo e($pai['id']); ?>" data-direcao="cima"
                                    <?php echo $i === 0 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($pai['nome']); ?> para cima">↑</button>
                            <button type="button" class="btn-acao" data-action="mover-categoria" hidden
                                    data-id="<?php echo e($pai['id']); ?>" data-direcao="baixo"
                                    <?php echo $i === count($arvore) - 1 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($pai['nome']); ?> para baixo">↓</button>
                        </span>
                    </div>
                    <div class="subcategorias" data-subcategorias-for="<?php echo e($pai['id']); ?>" hidden>
                        <p class="categorias-topo"<?php echo !empty($formulario) ? ' hidden' : ''; ?>>
                            <button type="button" class="btn btn-secondary" data-action="nova-subcategoria"
                                    data-parent-id="<?php echo e($pai['id']); ?>"<?php echo !empty($formulario) ? ' hidden' : ''; ?>>+ Nova subcategoria</button>
                            <label class="ordenar-toggle"><input type="checkbox" data-ordenar-escopo="filhos" data-parent-id="<?php echo e($pai['id']); ?>"> Ordenar</label>
                        </p>
                        <?php if ($pai['filhos'] === []): ?>
                            <p class="muted">Nenhuma subcategoria ainda.</p>
                        <?php else: ?>
                            <ul class="categorias-lista categorias-lista--sub">
                                <?php foreach ($pai['filhos'] as $j => $filho): ?>
                                    <li class="categoria-item" data-categoria-id="<?php echo e($filho['id']); ?>">
                                        <div class="categoria-linha">
                                            <span class="categoria-toggle-static">
                                                <span class="categoria-codigo"><?php echo e($filho['codigo']); ?></span>
                                                <span class="categoria-nome"><?php echo e($filho['nome']); ?></span>
                                            </span>
                                            <span class="categoria-acoes" data-acoes-escopo="filhos" data-parent-id="<?php echo e($pai['id']); ?>">
                                                <button type="button" class="btn-acao btn-acao--icone" data-action="editar-categoria"
                                                        data-id="<?php echo e($filho['id']); ?>" data-nome="<?php echo e($filho['nome']); ?>"
                                                        aria-label="Editar <?php echo e($filho['nome']); ?>" title="Editar"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>
                                                <button type="button" class="btn-acao" data-action="mover-categoria" hidden
                                                        data-id="<?php echo e($filho['id']); ?>" data-direcao="cima"
                                                        <?php echo $j === 0 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($filho['nome']); ?> para cima">↑</button>
                                                <button type="button" class="btn-acao" data-action="mover-categoria" hidden
                                                        data-id="<?php echo e($filho['id']); ?>" data-direcao="baixo"
                                                        <?php echo $j === count($pai['filhos']) - 1 ? 'disabled' : ''; ?> aria-label="Mover <?php echo e($filho['nome']); ?> para baixo">↓</button>
                                            </span>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
