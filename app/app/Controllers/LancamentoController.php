<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\CartaoService;
use App\Services\CategoriaService;
use App\Services\ContaService;
use App\Services\LancamentoService;
use App\Repositories\LancamentoHistoricoRepository;
use DateTimeImmutable;

final class LancamentoController
{
    private function isAjax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'; }

    private function responder(array $extra = []): void
    {
        Auth::requireAuth();
        $dados = array_merge([
            'title' => 'Novo Lançamento — meu_financeiro',
            'contas' => (new ContaService())->listar((int)Auth::userId()),
            'cartoes' => (new CartaoService())->listar((int)Auth::userId()),
            'categorias' => (new CategoriaService())->listarArvore((int)Auth::userId()),
            'errors' => [], 'old' => [], 'aviso' => null,
        ], $extra);
        if ($this->isAjax()) View::partial('lancamentos', 'painel', $dados);
        else View::render('lancamentos/index', $dados);
    }

    private function dadosHistorico(array $entrada): array
    {
        $hoje = new DateTimeImmutable('today');
        $inicioPadrao = $hoje->modify('first day of previous month')->format('Y-m-d');
        $fimPadrao = $hoje->modify('first day of next month')->modify('last day of this month')->format('Y-m-d');
        $inicio = (string)($entrada['inicio'] ?? $inicioPadrao); $fim=(string)($entrada['fim'] ?? $fimPadrao);
        $dataValida=static fn(string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)===1 && checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4));
        if (!$dataValida($inicio)) $inicio=$inicioPadrao;
        if (!$dataValida($fim)) $fim=$fimPadrao;
        $filtros = [
            'tipo' => in_array($entrada['tipo_historico'] ?? $entrada['tipo'] ?? 'conta', ['conta','cartao'], true) ? ($entrada['tipo_historico'] ?? $entrada['tipo'] ?? 'conta') : 'conta',
            'conta_id' => max(0, (int)($entrada['fonte_conta_id'] ?? $entrada['conta_id'] ?? 0)), 'cartao_id' => max(0, (int)($entrada['fonte_cartao_id'] ?? $entrada['cartao_id'] ?? 0)),
            'cartao_modo' => ($entrada['cartao_modo'] ?? 'registro') === 'vencimento' ? 'vencimento' : 'registro',
            'inicio' => $inicio, 'fim' => $fim,
            'ordem' => ($entrada['ordem'] ?? 'crescente') === 'decrescente' ? 'decrescente' : 'crescente',
            'categoria_id' => max(0, (int)($entrada['filtro_categoria_id'] ?? $entrada['categoria_id'] ?? 0)), 'subcategoria_id' => max(0, (int)($entrada['filtro_subcategoria_id'] ?? $entrada['subcategoria_id'] ?? 0)),
            'visualizacao' => in_array($entrada['visualizacao'] ?? 'diaria', ['diaria','valor','categoria','subcategoria'], true) ? ($entrada['visualizacao'] ?? 'diaria') : 'diaria',
        ];
        $repo=new LancamentoHistoricoRepository(); $historico=$repo->buscar((int)Auth::userId(),$filtros);
        $meses=[];$saldos=[];$mes=(new DateTimeImmutable(substr($inicio,0,7).'-01'));$fimMes=new DateTimeImmutable(substr($fim,0,7).'-01');
        while($mes<=$fimMes){$chave=$mes->format('Y-m');$meses[]=$chave;if($filtros['tipo']==='conta')$saldos[$chave]=$repo->saldoAte((int)Auth::userId(),$mes->modify('last day of this month')->format('Y-m-d'),$filtros['conta_id']);$mes=$mes->modify('+1 month');}
        return ['filtros'=>$filtros,'historico'=>$historico,'meses'=>$meses,'saldos'=>$saldos];
    }

    public function index(): void
    {
        Auth::requireAuth(); $this->responder($this->dadosHistorico($_GET));
    }

    public function store(): void
    {
        Auth::requireAuth();
        $result = (new LancamentoService())->registrar((int)Auth::userId(), $_POST);
        $this->responder($result['success']
            ? array_merge($this->dadosHistorico($_POST), ['aviso' => 'Lançamento registrado.', 'old' => $result['old']])
            : ['errors' => $result['errors'], 'old' => $result['old']]);
    }

    public function update(): void
    {
        Auth::requireAuth();
        $result=(new LancamentoService())->editar((int)Auth::userId(),$_POST);
        $this->responder($result['success'] ? array_merge($this->dadosHistorico($_POST),['aviso'=>'Lançamento atualizado.']) : ['errors'=>$result['errors'],'old'=>$result['old']]);
    }
}
