<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CategoriaRepository;
use PDOException;

/**
 * Regras das categorias em 2 níveis, por usuário.
 *
 * O código exibido (01, 01.01, ...) é calculado aqui, na leitura, pela
 * posição de `ordem` entre os irmãos — não é coluna nem chave. Mover um
 * item troca `ordem` com o vizinho; `id` nunca muda, então lançamentos
 * já registrados não são afetados.
 */
final class CategoriaService
{
    public const NOME_MAX = 100;
    public const MAX_POR_ESCOPO = 99;

    private CategoriaRepository $categorias;

    public function __construct()
    {
        $this->categorias = new CategoriaRepository();
    }

    /**
     * Árvore ordenada para apresentação, com código calculado.
     *
     * @return list<array{id:int, nome:string, codigo:string, ordem:int, nivel:int, parent_id:?int,
     *                     filhos:list<array{id:int, nome:string, codigo:string, ordem:int, nivel:int, parent_id:int}>}>
     */
    public function listarArvore(int $usuarioId): array
    {
        $linhas = $this->categorias->listarPorUsuario($usuarioId);

        $filhosPorPai = [];
        $principais = [];
        foreach ($linhas as $linha) {
            if ($linha['parent_id'] === null) {
                $principais[] = $linha;
            } else {
                $filhosPorPai[(int) $linha['parent_id']][] = $linha;
            }
        }

        $arvore = [];
        foreach ($principais as $i => $pai) {
            $codigoPai = sprintf('%02d', $i + 1);
            $filhos = [];
            foreach ($filhosPorPai[(int) $pai['id']] ?? [] as $j => $filho) {
                $filhos[] = [
                    'id' => (int) $filho['id'],
                    'nome' => $filho['nome'],
                    'codigo' => $codigoPai . '.' . sprintf('%02d', $j + 1),
                    'ordem' => (int) $filho['ordem'],
                    'nivel' => 2,
                    'parent_id' => (int) $filho['parent_id'],
                ];
            }
            $arvore[] = [
                'id' => (int) $pai['id'],
                'nome' => $pai['nome'],
                'codigo' => $codigoPai,
                'ordem' => (int) $pai['ordem'],
                'nivel' => 1,
                'parent_id' => null,
                'filhos' => $filhos,
            ];
        }
        return $arvore;
    }

    /** @return array<string,mixed>|null */
    public function buscar(int $usuarioId, int $id): ?array
    {
        return $this->categorias->findByIdForUser($id, $usuarioId);
    }

    /** Reutiliza ou cria categoria nomeada, respeitando escopo e ordem. */
    public function garantirCategoria(int $usuarioId, ?int $parentId, string $nome): int
    {
        $existente = $this->categorias->buscarPorNome($usuarioId, $parentId, $nome);
        if ($existente !== null) return (int)$existente['id'];
        $ordem = $this->categorias->proximaOrdem($usuarioId, $parentId);
        if ($ordem > self::MAX_POR_ESCOPO) {
            throw new \RuntimeException('Limite de categorias atingido.');
        }
        return $this->categorias->create($usuarioId, $parentId, $nome, $ordem);
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>} */
    public function criar(int $usuarioId, array $input): array
    {
        $nome = trim((string) ($input['nome'] ?? ''));
        $parentId = $this->parentIdDe($input);
        $old = ['nome' => $nome, 'parent_id' => $parentId];

        $errors = $this->validarNome($nome);
        if ($parentId !== null) {
            $pai = $this->categorias->findByIdForUser($parentId, $usuarioId);
            if ($pai === null) {
                $errors['parent_id'] = 'Categoria principal não encontrada.';
            } elseif ($pai['parent_id'] !== null) {
                $errors['parent_id'] = 'Subcategoria só pode ser criada sob uma categoria principal.';
            }
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => $old];
        }

        try {
            $ordem = $this->categorias->proximaOrdem($usuarioId, $parentId);
            if ($ordem > self::MAX_POR_ESCOPO) {
                return ['success' => false, 'errors' => ['nome' => 'Limite de ' . self::MAX_POR_ESCOPO . ' itens neste nível.'], 'old' => $old];
            }
            if ($this->categorias->existeNome($usuarioId, $parentId, $nome)) {
                return ['success' => false, 'errors' => ['nome' => 'Já existe uma categoria com este nome neste nível.'], 'old' => $old];
            }
            $this->categorias->create($usuarioId, $parentId, $nome, $ordem);
        } catch (PDOException $e) {
            error_log('Falha ao criar categoria: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['nome' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $old];
        }

        return ['success' => true, 'errors' => [], 'old' => []];
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>} */
    public function renomear(int $usuarioId, array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $nome = trim((string) ($input['nome'] ?? ''));
        $old = ['id' => $id, 'nome' => $nome];

        $errors = $this->validarNome($nome);
        $categoria = $id > 0 ? $this->categorias->findByIdForUser($id, $usuarioId) : null;
        if ($categoria === null) {
            $errors['id'] = 'Categoria não encontrada.';
        } elseif ($this->categorias->existeNome($usuarioId, $categoria['parent_id'] !== null ? (int) $categoria['parent_id'] : null, $nome, $id)) {
            $errors['nome'] = 'Já existe uma categoria com este nome neste nível.';
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => $old];
        }

        try {
            $this->categorias->rename($id, $usuarioId, $nome);
        } catch (PDOException $e) {
            error_log('Falha ao renomear categoria: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['nome' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $old];
        }

        return ['success' => true, 'errors' => [], 'old' => []];
    }

    /**
     * Move um item para cima ou para baixo entre os irmãos (mesmo escopo).
     * Nível 1: move a árvore inteira (os filhos acompanham via parent_id).
     *
     * @return array{success:bool, errors:array<string,string>, old:array<string,mixed>}
     */
    public function mover(int $usuarioId, array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $direcao = (string) ($input['direcao'] ?? '');
        $old = ['id' => $id, 'direcao' => $direcao];

        if ($id <= 0 || !in_array($direcao, ['cima', 'baixo'], true)) {
            return ['success' => false, 'errors' => ['id' => 'Movimento inválido.'], 'old' => $old];
        }
        $categoria = $this->categorias->findByIdForUser($id, $usuarioId);
        if ($categoria === null) {
            return ['success' => false, 'errors' => ['id' => 'Categoria não encontrada.'], 'old' => $old];
        }

        $parentId = $categoria['parent_id'] !== null ? (int) $categoria['parent_id'] : null;
        $irmaos = $this->categorias->listarIrmaos($usuarioId, $parentId);
        $posicao = null;
        foreach ($irmaos as $i => $irmao) {
            if ((int) $irmao['id'] === $id) {
                $posicao = $i;
                break;
            }
        }
        if ($posicao === null) {
            return ['success' => false, 'errors' => ['id' => 'Categoria não encontrada.'], 'old' => $old];
        }

        $vizinho = $direcao === 'cima' ? ($irmaos[$posicao - 1] ?? null) : ($irmaos[$posicao + 1] ?? null);
        if ($vizinho === null) {
            return ['success' => false, 'errors' => ['id' => $direcao === 'cima' ? 'Já está no início da lista.' : 'Já está no fim da lista.'], 'old' => $old];
        }

        try {
            $this->categorias->trocarOrdem(
                $id,
                (int) $categoria['ordem'],
                (int) $vizinho['id'],
                (int) $vizinho['ordem'],
                $usuarioId
            );
        } catch (PDOException $e) {
            error_log('Falha ao mover categoria: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['id' => 'Não foi possível mover agora. Tente de novo.'], 'old' => $old];
        }

        return ['success' => true, 'errors' => [], 'old' => []];
    }

    /** @return array<string,string> */
    private function validarNome(string $nome): array
    {
        if ($nome === '') {
            return ['nome' => 'Informe o nome da categoria.'];
        }
        if (mb_strlen($nome) > self::NOME_MAX) {
            return ['nome' => 'O nome precisa ter no máximo ' . self::NOME_MAX . ' caracteres.'];
        }
        return [];
    }

    private function parentIdDe(array $input): ?int
    {
        $bruto = $input['parent_id'] ?? null;
        if ($bruto === null || $bruto === '' || (is_string($bruto) && trim($bruto) === '')) {
            return null;
        }
        $id = (int) $bruto;
        return $id > 0 ? $id : null;
    }
}
