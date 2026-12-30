<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\CategoriaService;
use Tests\Support\TestCaseBase;

/**
 * Categorias em 2 níveis: regras de CategoriaService contra o Postgres
 * real (códigos calculados na leitura, unicidade por escopo, limite 99,
 * troca de `ordem` entre irmãos e isolamento por usuário).
 */
final class CategoriaServiceTest extends TestCaseBase
{
    private CategoriaService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CategoriaService();
    }

    private function criar(int $userId, string $nome, ?int $parentId = null): array
    {
        return $this->service->criar($userId, ['nome' => $nome, 'parent_id' => $parentId]);
    }

    public function testCriarPrincipalAtribuiCodigo01(): void
    {
        $userId = $this->criarUsuario('a@teste.local');

        $resultado = $this->criar($userId, 'Alimentação');

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $arvore = $this->service->listarArvore($userId);
        $this->assertCount(1, $arvore);
        $this->assertSame('01', $arvore[0]['codigo']);
        $this->assertSame('Alimentação', $arvore[0]['nome']);
        $this->assertSame(1, $arvore[0]['nivel']);
        $this->assertSame([], $arvore[0]['filhos']);
    }

    public function testCriarSubcategoriaCalculaCodigoFilho(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Alimentação');
        $this->criar($userId, 'Moradia');
        $paiId = $this->idDe($userId, 'Alimentação');

        $resultado = $this->criar($userId, 'Mercado', $paiId);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $arvore = $this->service->listarArvore($userId);
        $this->assertSame('01.01', $arvore[0]['filhos'][0]['codigo']);
        $this->assertSame(2, $arvore[0]['filhos'][0]['nivel']);
        $this->assertSame('02', $arvore[1]['codigo']);
    }

    public function testSubcategoriaSobSubcategoriaEhRecusada(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Alimentação');
        $paiId = $this->idDe($userId, 'Alimentação');
        $this->criar($userId, 'Mercado', $paiId);
        $filhoId = $this->idDe($userId, 'Mercado');

        $resultado = $this->criar($userId, 'Nível 3', $filhoId);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('parent_id', $resultado['errors']);
    }

    public function testParentDeOutroUsuarioEhRecusado(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $this->criar($dono, 'Alimentação');
        $paiId = $this->idDe($dono, 'Alimentação');

        $resultado = $this->criar($outro, 'Mercado', $paiId);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('parent_id', $resultado['errors']);
    }

    public function testParentVazioOuZeroCriaPrincipal(): void
    {
        $userId = $this->criarUsuario('a@teste.local');

        $this->assertTrue($this->service->criar($userId, ['nome' => 'A', 'parent_id' => ''])['success']);
        $this->assertTrue($this->service->criar($userId, ['nome' => 'B', 'parent_id' => 0])['success']);
        $this->assertTrue($this->service->criar($userId, ['nome' => 'C'])['success']);

        $arvore = $this->service->listarArvore($userId);
        $this->assertSame(['01', '02', '03'], array_column($arvore, 'codigo'));
    }

    public function testNomeVazioOuLongoEhRecusado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');

        $this->assertArrayHasKey('nome', $this->criar($userId, '   ')['errors']);
        $this->assertArrayHasKey('nome', $this->criar($userId, str_repeat('x', CategoriaService::NOME_MAX + 1))['errors']);
        $this->assertTrue($this->criar($userId, str_repeat('x', CategoriaService::NOME_MAX))['success']);
    }

    public function testNomeDuplicadoNoMesmoEscopoEhRecusadoSemDistinguirMaiusculas(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Alimentação');

        $resultado = $this->criar($userId, 'ALIMENTAÇÃO');

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('nome', $resultado['errors']);
    }

    public function testMesmoNomeEmEscoposDiferentesEhPermitido(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Compras');
        $paiId = $this->idDe($userId, 'Compras');

        // Subcategoria com o mesmo nome do pai (escopo diferente) e
        // principal com nome já usado como subcategoria de outro pai.
        $this->assertTrue($this->criar($userId, 'Compras', $paiId)['success']);
        $this->assertTrue($this->criar($userId, 'Mercado')['success']);
    }

    public function testLimite99PorEscopo(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        for ($i = 1; $i <= CategoriaService::MAX_POR_ESCOPO; $i++) {
            $this->assertTrue($this->criar($userId, "Cat {$i}")['success'], "falhou ao criar {$i}");
        }

        $resultado = $this->criar($userId, 'Cat 100');

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('nome', $resultado['errors']);
    }

    public function testRenomearPreservaIdEErroEmDuplicado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Antigo');
        $this->criar($userId, 'Outro');
        $id = $this->idDe($userId, 'Antigo');

        $this->assertTrue($this->service->renomear($userId, ['id' => $id, 'nome' => 'Novo'])['success']);
        $this->assertSame('Novo', $this->service->listarArvore($userId)[0]['nome']);
        // Manter o próprio nome não é duplicado.
        $this->assertTrue($this->service->renomear($userId, ['id' => $id, 'nome' => 'Novo'])['success']);
        // Nome de irmão é duplicado.
        $this->assertArrayHasKey('nome', $this->service->renomear($userId, ['id' => $id, 'nome' => 'Outro'])['errors']);
    }

    public function testRenomearDeOutroUsuarioNaoEncontra(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $this->criar($dono, 'Alimentação');
        $id = $this->idDe($dono, 'Alimentação');

        $resultado = $this->service->renomear($outro, ['id' => $id, 'nome' => 'Roubado']);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('id', $resultado['errors']);
    }

    public function testMoverParaBaixoTrocaPosicaoECodigo(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'A');
        $this->criar($userId, 'B');
        $this->criar($userId, 'C');
        $idA = $this->idDe($userId, 'A');

        $this->assertTrue($this->service->mover($userId, ['id' => $idA, 'direcao' => 'baixo'])['success']);

        $arvore = $this->service->listarArvore($userId);
        $this->assertSame(['B', 'A', 'C'], array_column($arvore, 'nome'));
        $this->assertSame(['01', '02', '03'], array_column($arvore, 'codigo'));
        // id não muda com a reorganização.
        $this->assertSame($idA, $arvore[1]['id']);
    }

    public function testMoverNosLimitesEhRecusado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'A');
        $this->criar($userId, 'B');

        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => $this->idDe($userId, 'A'), 'direcao' => 'cima'])['errors']);
        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => $this->idDe($userId, 'B'), 'direcao' => 'baixo'])['errors']);
        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => $this->idDe($userId, 'A'), 'direcao' => 'lado'])['errors']);
    }

    public function testMoverSubcategoriaApenasEntreIrmaos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->criar($userId, 'Alimentação');
        $paiId = $this->idDe($userId, 'Alimentação');
        $this->criar($userId, 'Mercado', $paiId);
        $this->criar($userId, 'Restaurante', $paiId);

        $this->assertTrue($this->service->mover($userId, ['id' => $this->idDe($userId, 'Mercado'), 'direcao' => 'baixo'])['success']);

        $filhos = $this->service->listarArvore($userId)[0]['filhos'];
        $this->assertSame(['Restaurante', 'Mercado'], array_column($filhos, 'nome'));
        $this->assertSame(['01.01', '01.02'], array_column($filhos, 'codigo'));
    }

    public function testListarArvoreIsolaUsuarios(): void
    {
        $a = $this->criarUsuario('a@teste.local');
        $b = $this->criarUsuario('b@teste.local');
        $this->criar($a, 'Só do A');

        $this->assertCount(1, $this->service->listarArvore($a));
        $this->assertSame([], $this->service->listarArvore($b));
    }

    private function idDe(int $userId, string $nome): int
    {
        foreach ($this->service->listarArvore($userId) as $item) {
            if ($item['nome'] === $nome) {
                return $item['id'];
            }
            foreach ($item['filhos'] as $filho) {
                if ($filho['nome'] === $nome) {
                    return $filho['id'];
                }
            }
        }
        $this->fail("categoria '{$nome}' não encontrada para o usuário {$userId}");
    }
}
