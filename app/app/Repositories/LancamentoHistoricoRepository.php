<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class LancamentoHistoricoRepository
{
    private PDO $pdo;
    public function __construct() { $this->pdo = Database::connection(); }

    public function buscar(int $usuarioId, array $f): array
    {
        $params = ['uid' => $usuarioId, 'inicio' => $f['inicio'], 'fim' => $f['fim']];
        $categoriaId=(int)($f['categoria_id']??0); $subcategoriaId=(int)($f['subcategoria_id']??0);
        $ordem = ($f['ordem'] ?? 'crescente') === 'decrescente' ? 'DESC' : 'ASC';
        if (($f['tipo'] ?? 'conta') === 'conta') {
            $categoriaSql=''; if($categoriaId>0){$categoriaSql=' AND (l.categoria_id=:cat OR c.parent_id=:cat2)';$params['cat']=$categoriaId;$params['cat2']=$categoriaId;} if($subcategoriaId>0){$categoriaSql=' AND l.categoria_id=:subcat';$params['subcat']=$subcategoriaId;}
            $conta = (int)($f['conta_id'] ?? 0);
            $sql = "SELECT l.id, l.conta_id AS fonte_id, l.data, l.descricao, l.valor_centavos, l.origem,
                           l.categoria_id, c.nome AS categoria_nome, c.parent_id, cp.nome AS categoria_pai,
                           a.apelido AS fonte_nome, NULL::bigint AS evento_id, NULL::int AS parcelas,
                           COALESCE(a.saldo_anterior_centavos,0) + COALESCE((SELECT SUM(l2.valor_centavos) FROM lancamentos l2 WHERE l2.conta_id=l.conta_id AND l2.data<=l.data),0) AS saldo_acumulado
                    FROM lancamentos l JOIN contas a ON a.id=l.conta_id
                    LEFT JOIN categorias c ON c.id=l.categoria_id LEFT JOIN categorias cp ON cp.id=c.parent_id
                    WHERE l.usuario_id=:uid AND l.data BETWEEN :inicio AND :fim
                      " . ($conta > 0 ? 'AND l.conta_id=:fonte ' : '') . $categoriaSql . " ORDER BY l.data $ordem, l.id $ordem";
            if ($conta > 0) $params['fonte'] = $conta;
        } elseif (($f['cartao_modo'] ?? 'registro') === 'vencimento') {
            $categoriaSql=''; if($categoriaId>0){$categoriaSql=' AND (e.categoria_id=:cat OR c.parent_id=:cat2)';$params['cat']=$categoriaId;$params['cat2']=$categoriaId;} if($subcategoriaId>0){$categoriaSql=' AND e.categoria_id=:subcat';$params['subcat']=$subcategoriaId;}
            $cartao = (int)($f['cartao_id'] ?? 0);
            $sql = "SELECT p.lancamento_id AS id, e.cartao_id AS fonte_id, p.vencimento AS data, e.descricao,
                           p.valor_centavos, 'previsao_cartao' AS origem, e.categoria_id,
                           c.nome AS categoria_nome, c.parent_id, cp.nome AS categoria_pai, ca.descricao AS fonte_nome,
                           e.id AS evento_id, p.numero_parcela AS numero_parcela, e.quantidade_parcelas AS parcelas,
                           e.data AS data_registro, e.valor_centavos AS valor_total
                    FROM parcelas_cartao_previstas p JOIN eventos_cartao e ON e.id=p.evento_cartao_id
                    JOIN cartoes ca ON ca.id=e.cartao_id LEFT JOIN categorias c ON c.id=e.categoria_id LEFT JOIN categorias cp ON cp.id=c.parent_id
                    WHERE e.usuario_id=:uid AND p.vencimento BETWEEN :inicio AND :fim " . ($cartao > 0 ? 'AND e.cartao_id=:fonte ' : '') . $categoriaSql . " ORDER BY p.vencimento $ordem, p.numero_parcela $ordem";
            if ($cartao > 0) $params['fonte'] = $cartao;
        } else {
            $categoriaSql=''; if($categoriaId>0){$categoriaSql=' AND (e.categoria_id=:cat OR c.parent_id=:cat2)';$params['cat']=$categoriaId;$params['cat2']=$categoriaId;} if($subcategoriaId>0){$categoriaSql=' AND e.categoria_id=:subcat';$params['subcat']=$subcategoriaId;}
            $cartao = (int)($f['cartao_id'] ?? 0);
            $sql = "SELECT e.id, e.cartao_id AS fonte_id, e.data, e.descricao, e.valor_centavos, 'cartao' AS origem,
                           e.categoria_id, c.nome AS categoria_nome, c.parent_id, cp.nome AS categoria_pai,
                           ca.descricao AS fonte_nome, e.id AS evento_id, e.quantidade_parcelas AS parcelas,
                           (SELECT min(p.vencimento) FROM parcelas_cartao_previstas p WHERE p.evento_cartao_id=e.id) AS primeira,
                           (SELECT max(p.vencimento) FROM parcelas_cartao_previstas p WHERE p.evento_cartao_id=e.id) AS ultima
                    FROM eventos_cartao e JOIN cartoes ca ON ca.id=e.cartao_id
                    LEFT JOIN categorias c ON c.id=e.categoria_id LEFT JOIN categorias cp ON cp.id=c.parent_id
                    WHERE e.usuario_id=:uid AND e.data BETWEEN :inicio AND :fim " . ($cartao > 0 ? 'AND e.cartao_id=:fonte ' : '') . $categoriaSql . " ORDER BY e.data $ordem, e.id $ordem";
            if ($cartao > 0) $params['fonte'] = $cartao;
        }
        $stmt = $this->pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    }

    public function saldoAte(int $usuarioId, string $data, int $contaId = 0): int
    {
        $stmt=$this->pdo->prepare("SELECT COALESCE(SUM(COALESCE(a.saldo_anterior_centavos,0)+COALESCE(x.total,0)),0) FROM contas a LEFT JOIN (SELECT conta_id,SUM(valor_centavos) total FROM lancamentos WHERE usuario_id=:uid AND data<=:data GROUP BY conta_id) x ON x.conta_id=a.id WHERE a.usuario_id=:uid2 AND (:conta=0 OR a.id=:conta2)");
        $stmt->execute(['uid'=>$usuarioId,'uid2'=>$usuarioId,'data'=>$data,'conta'=>$contaId,'conta2'=>$contaId]); return (int)$stmt->fetchColumn();
    }
}
