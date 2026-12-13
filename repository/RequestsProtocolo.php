<?php

require_once __DIR__ . "/../database/connection.php";
require_once __DIR__ . "/../utils/UtilsDb.php";
require_once __DIR__ . "/../utils/Utils.php";

class RequestsProtocolo extends UtilsDb {

    // ALTERAÇÃO: gera três marcadores por apresentante (nome, documento e FK).
    private function safeGetStringPlaceholderApresentanteDocumentoFk(int $quantidade): string {
        return implode(", ", array_fill(0, $quantidade, "(?, ?, ?)"));
    }

    // ALTERAÇÃO: parâmetros variáveis permitem vincular cada valor ao seu marcador SQL.
    public function safeSetApresentantes(array $apresentantes, int $idProtocolo): bool {
        if (empty($apresentantes)) return false;
        $sql = "INSERT INTO apresentantes (nome, documento, id_protocolo) VALUES " .
            $this->safeGetStringPlaceholderApresentanteDocumentoFk(count($apresentantes));
        $params = [];
        foreach ($apresentantes as $apresentante) {
            $params[] = trim((string) ($apresentante["nome"] ?? ""));
            $params[] = $apresentante["documento"] ?? null;
            $params[] = $idProtocolo;
        }
        return $this->dbRequest($sql, ...$params);
    }

    // ALTERAÇÃO: uma transação evita protocolo sem apresentantes quando uma etapa falha.
    public function safeSetProtocolo(string $codigo, string $servico, array $apresentantes,
        string $dataAbertura, string $descricao, string $custas, string $pagamento,
        string $responsavel): bool {
        if (empty($apresentantes)) return false;
        $sql = "INSERT INTO protocolos (codigo, servico, descricao, data_abertura, custas, pagamento, responsavel)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $this->connDb->begin_transaction();
        try {
            $this->dbRequest($sql, $codigo, $servico, $descricao, $dataAbertura, $custas, $pagamento, $responsavel);
            $id = $this->get_last_insert_id();
            if (!$this->safeSetApresentantes($apresentantes, $id)) {
                throw new RuntimeException("Falha ao gravar apresentantes.");
            }
            $this->connDb->commit();
            return true;
        } catch (Throwable $erro) {
            $this->connDb->rollback();
            throw $erro;
        }
    }

    // ALTERAÇÃO: usa o FK definido no schema e retorna os campos para a tela de consulta.
    public function safeGetProtocolo(string $codigo, string $responsavel): array {
        // ALTERAÇÃO: omite responsavel (hashh interno) da resposta que será enviada ao frontend.
        $sql = "SELECT p.codigo, p.servico, p.descricao, p.data_abertura, p.situacao,
                       p.custas, p.pagamento,
                       a.nome AS apresentante_nome, a.documento AS apresentante_documento
                FROM protocolos p
                LEFT JOIN apresentantes a ON p.id = a.id_protocolo
                WHERE p.codigo = ? AND p.responsavel = ?";
        return $this->dbQuery($sql, $codigo, $responsavel);
    }

    public function safeGetSituacaoPagamentoProtocolo(string $codigoProtocolo, string $responsavel) {
        return $this->dbQuery("SELECT pagamento FROM protocolos WHERE codigo = ? AND responsavel = ?", $codigoProtocolo, $responsavel);
    }

    public function safeGetSituacaoDoProtocolo(string $codigoProtocolo, string $responsavel) {
        return $this->dbQuery("SELECT situacao FROM protocolos WHERE codigo = ? AND responsavel = ?", $codigoProtocolo, $responsavel)[0]["situacao"];
    }

    // ALTERAÇÃO: atualizações usam a chave composta já definida no banco.
    public function safeUpdateCustas(string $codigo, string $responsavel, float $custas): int {
        return $this->dbRequest("UPDATE protocolos SET custas = ? WHERE codigo = ? AND responsavel = ?",
            $custas, $codigo, $responsavel);
    }

    // ALTERAÇÃO: ordena os valores conforme os marcadores da consulta.
    public function safeUpdateDescricao(string $codigo, string $responsavel, string $descricao): int {
        return $this->dbRequest("UPDATE protocolos SET descricao = ? WHERE codigo = ? AND responsavel = ?",
            $descricao, $codigo, $responsavel);
    }

    // ALTERAÇÃO: impede atualizar protocolo pertencente a outro responsável.
    public function safeUpdateSituacao(string $codigo, string $responsavel, int $situacao): int {
        return $this->dbRequest("UPDATE protocolos SET situacao = ? WHERE codigo = ? AND responsavel = ?",
            $situacao, $codigo, $responsavel);
    }

    // ALTERAÇÃO: permite marcar e desmarcar pagamento para o protocolo correto.
    public function safeUpdatePagamento(string $codigo, string $responsavel, int $pagamento): int {
        return $this->dbRequest("UPDATE protocolos SET pagamento = ? WHERE codigo = ? AND responsavel = ?",
            $pagamento, $codigo, $responsavel);
    }

    // ALTERAÇÃO: consulta resumida usada pela listagem; admin fica fora do escopo inicial.
    public function safeGetProtocoloSituacao(int $situacao, string $responsavel): array {
        $sql = "SELECT codigo, servico, data_abertura, situacao, custas, pagamento
                FROM protocolos WHERE situacao = ? AND responsavel = ? ORDER BY data_abertura DESC";
        return $this->dbQuery($sql, $situacao, $responsavel);
    }

    // ALTERAÇÃO: monta marcadores seguros para IN e não executa UPDATE com lista vazia.
    private function safeSetProtocolosAtrasados(): bool {
        $abertos = $this->dbQuery("SELECT id, servico, data_abertura FROM protocolos WHERE situacao = ?", 1);
        $ids = Utils::filtrarIdsAtrasados($abertos);
        if (empty($ids)) return true;
        $marcadores = implode(", ", array_fill(0, count($ids), "?"));
        return (bool) $this->dbRequest("UPDATE protocolos SET situacao = 4 WHERE id IN ($marcadores)", ...$ids);
    }

    public function registrarExecucaoSetProtocolosAtrasados(): bool {
        // ALTERAÇÃO: agrupa o objeto antes de chamar format para compatibilidade sintática do PHP.
        $hoje = (new DateTime("now", new DateTimeZone("America/Manaus")))->format("Y-m-d");
        // ALTERAÇÃO: identificador estável da rotina global cuja última execução é controlada.
        $chave = "atualiza_atrasados";

        $this->connDb->begin_transaction();

        try {
            // ALTERAÇÃO: fornece a chave exigida pelo marcador SQL ao criar o registro de controle.
            $this->dbRequest("INSERT IGNORE INTO execucao_atrasados (chave, ultima_execucao) VALUES (?, NULL)", $chave);

            $controle = $this->dbQuery("SELECT ultima_execucao FROM execucao_atrasados WHERE chave = ? FOR UPDATE", $chave);
            // ALTERAÇÃO: agrupa o valor opcional antes de comparar a data registrada com hoje.
            if (($controle[0]["ultima_execucao"] ?? null) === $hoje) {
                $this->connDb->commit();
                return false;
            }

            $this->safeSetProtocolosAtrasados();

            $this->dbRequest(
                "UPDATE execucao_atrasados
                SET ultima_execucao = ?
                WHERE chave = ?",
                $hoje,
                $chave
            );

            $this->connDb->commit();
            return true;
        } catch (Throwable $erro) {
            $this->connDb->rollback();
            throw $erro;
        }
    }

    public function concluirAguardandoPagamento(string $codigoProtocolo, string $responsavel) {
        return $this->dbRequest(
            "UPDATE protocolos
            SET situacao = ?, pagamento = ?
            WHERE codigo = ? AND responsavel = ? AND situacao = ?",
            2, 1, $codigoProtocolo, $responsavel, 5
        );
    }

}

?>
