<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\CartaoService;
use App\Services\ContaService;
use App\Services\LancamentoService;
use App\Repositories\LancamentoHistoricoRepository;
use PDO;
use Tests\Support\TestCaseBase;

final class LancamentoServiceTest extends TestCaseBase
{
    public function testHistoricoListaContasEParcelasDeCartaoPelosFiltrosDePeriodo(): void
    {
        $user=$this->criarUsuario('historico@teste.local'); $conta=$this->criarConta($user); $cartao=$this->criarCartao($user,$conta);
        $service=new LancamentoService();
        $this->assertTrue($service->registrar($user,['tipo'=>'conta','conta_id'=>(string)$conta,'data'=>'2026-12-12','valor'=>'12,00','natureza'=>'receita'])['success']);
        $this->assertTrue($service->registrar($user,['tipo'=>'cartao','cartao_id'=>(string)$cartao,'data'=>'2026-12-12','valor'=>'90,00','parcelas'=>'3'])['success']);
        $repo=new LancamentoHistoricoRepository();
        $contas=$repo->buscar($user,['tipo'=>'conta','conta_id'=>0,'inicio'=>'2026-12-01','fim'=>'2026-12-31','ordem'=>'crescente']);
        $this->assertCount(1,$contas); $this->assertSame(1200,(int)$contas[0]['valor_centavos']);
        $this->assertSame(1200,$repo->saldoAte($user,'2026-12-31',$conta));
        $parcelas=$repo->buscar($user,['tipo'=>'cartao','cartao_id'=>0,'cartao_modo'=>'vencimento','inicio'=>'2026-12-01','fim'=>'2027-03-31','ordem'=>'crescente']);
        $this->assertCount(3,$parcelas); $this->assertSame(1,(int)$parcelas[0]['numero_parcela']);
        $eventos=$repo->buscar($user,['tipo'=>'cartao','cartao_id'=>$cartao,'cartao_modo'=>'registro','inicio'=>'2026-12-01','fim'=>'2026-12-31','ordem'=>'decrescente']);
        $this->assertCount(1,$eventos); $this->assertSame(3,(int)$eventos[0]['parcelas']);
    }

    public function testEdicaoDeEventoCartaoRefazParcelasPrevistas(): void
    {
        $user=$this->criarUsuario('edicao-evento@teste.local');$conta=$this->criarConta($user);$cartao=$this->criarCartao($user,$conta);$service=new LancamentoService();
        $this->assertTrue($service->registrar($user,['tipo'=>'cartao','cartao_id'=>(string)$cartao,'data'=>'2026-12-12','valor'=>'90,00','parcelas'=>'3'])['success']);
        $evento=(int)$this->pdo()->query('SELECT id FROM eventos_cartao')->fetchColumn();
        $resultado=$service->editar($user,['id'=>$evento,'tipo'=>'cartao','cartao_id'=>(string)$cartao,'data'=>'2026-12-05','valor'=>'40,00','parcelas'=>'2','descricao'=>'Ajustado','sem_categoria'=>'1']);
        $this->assertTrue($resultado['success'],json_encode($resultado));
        $this->assertSame(-4000,(int)$this->pdo()->query('SELECT valor_centavos FROM eventos_cartao')->fetchColumn());
        $this->assertSame(2,(int)$this->pdo()->query('SELECT count(*) FROM parcelas_cartao_previstas')->fetchColumn());
        $this->assertSame(-4000,(int)$this->pdo()->query('SELECT sum(valor_centavos) FROM parcelas_cartao_previstas')->fetchColumn());
    }
    private function criarConta(int $usuarioId): int
    {
        $this->assertTrue((new ContaService())->criar($usuarioId, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente'])['success']);
        return (int)(new ContaService())->listar($usuarioId)[0]['id'];
    }

    private function criarCartao(int $usuarioId, int $contaId): int
    {
        $service = new CartaoService();
        $this->assertTrue($service->criar($usuarioId, ['descricao' => 'Principal', 'dia_fechamento' => '10', 'dia_pagto' => '20', 'conta_id' => (string)$contaId])['success']);
        return (int)$service->listar($usuarioId)[0]['id'];
    }

    public function testContaBancariaRegistraValorComSinalNaDataInformada(): void
    {
        $user = $this->criarUsuario('lancamento@teste.local');
        $conta = $this->criarConta($user);
        $result = (new LancamentoService())->registrar($user, ['tipo' => 'conta', 'data' => '2026-12-15', 'valor' => '-12,34', 'conta_id' => (string)$conta]);
        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('2026-12-15', $result['old']['data']);
        $row = $this->pdo()->query('SELECT data::text, valor_centavos, origem FROM lancamentos')->fetch();
        $this->assertSame('2026-12-15', $row['data']);
        $this->assertSame(-1234, (int)$row['valor_centavos']);
        $this->assertSame('manual', $row['origem']);
    }

    public function testContaAplicaNaturezaSeparadamenteDoValorSemSinal(): void
    {
        $user = $this->criarUsuario('natureza@teste.local');
        $conta = $this->criarConta($user);
        $service = new LancamentoService();
        foreach (['despesa', 'receita'] as $natureza) {
            $result = $service->registrar($user, [
                'tipo' => 'conta', 'data' => '2026-12-15', 'valor' => '1.234,56',
                'natureza' => $natureza, 'conta_id' => (string)$conta,
            ]);
            $this->assertTrue($result['success'], json_encode($result));
        }
        $this->assertSame([-123456, 123456], array_map('intval', $this->pdo()->query('SELECT valor_centavos FROM lancamentos ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testDescricaoOpcionalECategoriaDeDoisNiveisSaoGravadasNaConta(): void
    {
        $user = $this->criarUsuario('classificacao@teste.local');
        $conta = $this->criarConta($user);
        $categorias = new \App\Services\CategoriaService();
        $this->assertTrue($categorias->criar($user, ['nome' => 'Casa'])['success']);
        $pai = $categorias->listarArvore($user)[0];
        $this->assertTrue($categorias->criar($user, ['nome' => 'Mercado', 'parent_id' => (string)$pai['id']])['success']);
        $filho = $categorias->listarArvore($user)[0]['filhos'][0];

        $result = (new LancamentoService())->registrar($user, [
            'tipo' => 'conta', 'data' => '2026-12-15', 'valor' => '25,00', 'natureza' => 'despesa',
            'descricao' => 'Compra semanal', 'categoria_id' => (string)$pai['id'],
            'subcategoria_id' => (string)$filho['id'], 'conta_id' => (string)$conta,
        ]);
        $this->assertTrue($result['success'], json_encode($result));
        $row = $this->pdo()->query('SELECT descricao, categoria_id FROM lancamentos')->fetch();
        $this->assertSame('Compra semanal', $row['descricao']);
        $this->assertSame((int)$filho['id'], (int)$row['categoria_id']);
    }

    public function testPersistenciaUsaUmUnicoCampoDeCategoriaPorTabela(): void
    {
        foreach (['lancamentos', 'eventos_cartao'] as $tabela) {
            $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :tabela AND column_name = :coluna');
            $stmt->execute(['tabela' => $tabela, 'coluna' => 'categoria_id']);
            $this->assertSame(1, (int)$stmt->fetchColumn(), $tabela . ' deve ter categoria_id');
            $stmt->execute(['tabela' => $tabela, 'coluna' => 'subcategoria_id']);
            $this->assertSame(0, (int)$stmt->fetchColumn(), $tabela . ' não deve duplicar subcategoria_id');
        }
    }

    public function testSemCategoriaIgnoraSelecoesEDescricaoPodeFicarVazia(): void
    {
        $user = $this->criarUsuario('sem-classificacao@teste.local');
        $conta = $this->criarConta($user);
        $result = (new LancamentoService())->registrar($user, [
            'tipo' => 'conta', 'data' => '2026-12-15', 'valor' => '25,00', 'natureza' => 'despesa',
            'descricao' => '', 'sem_categoria' => '1', 'categoria_id' => '999',
            'subcategoria_id' => '998', 'conta_id' => (string)$conta,
        ]);
        $this->assertTrue($result['success'], json_encode($result));
        $row = $this->pdo()->query('SELECT descricao, categoria_id FROM lancamentos')->fetch();
        $this->assertNull($row['descricao']);
        $this->assertNull($row['categoria_id']);
    }

    public function testDescricaoAcimaDeTrintaCaracteresEhRejeitada(): void
    {
        $user = $this->criarUsuario('descricao-longa@teste.local');
        $conta = $this->criarConta($user);
        $result = (new LancamentoService())->registrar($user, [
            'tipo' => 'conta', 'data' => '2026-12-15', 'valor' => '25,00', 'natureza' => 'despesa',
            'descricao' => str_repeat('x', 31), 'conta_id' => (string)$conta,
        ]);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('descricao', $result['errors']);
    }

    public function testCartaoDistribuiCentavosEPrevêVencimentosDeAcordoComFechamento(): void
    {
        $user = $this->criarUsuario('cartao-lancamento@teste.local');
        $conta = $this->criarConta($user);
        $cartao = $this->criarCartao($user, $conta);
        $categorias = new \App\Services\CategoriaService();
        $this->assertTrue($categorias->criar($user, ['nome' => 'Compras'])['success']);
        $paiCompra = $categorias->listarArvore($user)[0];
        $this->assertTrue($categorias->criar($user, ['nome' => 'Mercado', 'parent_id' => (string)$paiCompra['id']])['success']);
        $subCompra = $categorias->listarArvore($user)[0]['filhos'][0];
        $result = (new LancamentoService())->registrar($user, ['tipo' => 'cartao', 'data' => '2026-12-10', 'valor' => '100,00',
            'descricao' => 'Compra mercado', 'categoria_id' => (string)$paiCompra['id'], 'subcategoria_id' => (string)$subCompra['id'],
            'cartao_id' => (string)$cartao, 'parcelas' => '3']);
        $this->assertTrue($result['success'], json_encode($result));
        $rows = $this->pdo()->query('SELECT p.vencimento::text, p.valor_centavos, l.origem, l.conta_id FROM parcelas_cartao_previstas p JOIN lancamentos l ON l.id=p.lancamento_id ORDER BY p.numero_parcela')->fetchAll();
        $this->assertSame(['2026-12-20', '2027-01-20', '2027-02-20'], array_column($rows, 'vencimento'));
        $this->assertSame([-3334, -3333, -3333], array_map('intval', array_column($rows, 'valor_centavos')));
        $this->assertSame(-10000, array_sum(array_map('intval', array_column($rows, 'valor_centavos'))));
        $this->assertSame(['previsao_cartao', 'previsao_cartao', 'previsao_cartao'], array_column($rows, 'origem'));
        $this->assertSame([$conta, $conta, $conta], array_map('intval', array_column($rows, 'conta_id')));
        $this->assertSame(1, (int)$this->pdo()->query('SELECT COUNT(*) FROM eventos_cartao')->fetchColumn());
        $evento = $this->pdo()->query('SELECT valor_centavos, descricao, categoria_id FROM eventos_cartao')->fetch();
        $this->assertSame(-10000, (int)$evento['valor_centavos']);
        $this->assertSame('Compra mercado', $evento['descricao']);
        $this->assertSame((int)$subCompra['id'], (int)$evento['categoria_id']);
        $categoriaFatura = $this->pdo()->query("SELECT pai.nome AS categoria, filha.nome AS subcategoria FROM lancamentos l JOIN categorias filha ON filha.id=l.categoria_id JOIN categorias pai ON pai.id=filha.parent_id WHERE l.origem='previsao_cartao' LIMIT 1")->fetch();
        $this->assertSame(['categoria' => 'Cartões', 'subcategoria' => 'Fatura Agrupada'], $categoriaFatura);
    }

    public function testCompraAposFechamentoComecaNoCicloSeguinte(): void
    {
        $user = $this->criarUsuario('ciclo@teste.local');
        $conta = $this->criarConta($user);
        $cartao = $this->criarCartao($user, $conta);
        $result = (new LancamentoService())->registrar($user, ['tipo' => 'cartao', 'data' => '2026-12-11', 'valor' => '-1,00', 'cartao_id' => (string)$cartao, 'parcelas' => '1']);
        $this->assertTrue($result['success']);
        $this->assertSame('2027-01-20', $this->pdo()->query('SELECT vencimento::text FROM parcelas_cartao_previstas')->fetchColumn());
    }

    public function testRejeitaDataFutura(): void
    {
        $user = $this->criarUsuario('futura@teste.local');
        $conta = $this->criarConta($user);
        $result = (new LancamentoService())->registrar($user, ['tipo' => 'conta', 'data' => '2999-01-01', 'valor' => '1,00', 'conta_id' => (string)$conta]);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('data', $result['errors']);
        $this->assertSame(0, (int)$this->pdo()->query('SELECT COUNT(*) FROM lancamentos')->fetchColumn());
    }
}
