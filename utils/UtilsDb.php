<?php

require_once __DIR__ . "/Utils.php";

class UtilsDb {

    // ALTERAÇÃO: permite que o repositório use transações na mesma conexão.
    protected mysqli $connDb;

    public function __construct(mysqli $connection) {
        $this->connDb = $connection;
    }

    protected function dbQuery(string $sql, mixed ...$params): array {
        $stmt = $this->connDb->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->get_result();
        // ALTERAÇÃO: consome as linhas antes de fechar o statement para evitar resultado inválido.
        $linhas = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $linhas;
    }

    protected function dbRequest(string $sql, mixed ...$params): int {
        $stmt = $this->connDb->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->affected_rows > 0;
        $stmt->close();
        return $result;
    }

    public function get_last_insert_id(): int {
        return (int) $this->connDb->insert_id;
    }

    public function get_total_protocolos_responsavel(string $responsavel) {

        $dataCriacao = (new DateTime("now", new DateTimeZone("America/Manaus")))->format("Y-m-d");

        $sql = 
        "SELECT COUNT(*) as total
        FROM protocolos
        WHERE responsavel = ?
        AND data_abertura BETWEEN ? AND ?";

        $dataHoraInicio = $dataCriacao . " 00:00:00";
        $dataHoraFim = $dataCriacao . " 23:59:59";

        return $this->dbQuery($sql, $responsavel, $dataHoraInicio, $dataHoraFim)[0]["total"] + 1;
    }

    // ALTERAÇÃO: expande os IDs em marcadores SQL e ignora lista vazia com segurança.
    public function definir_atrasados(): bool {
        $ids = Utils::filtrarIdsAtrasados($this->get_protocolos_abertos());
        if (empty($ids)) return true;
        $marcadores = implode(", ", array_fill(0, count($ids), "?"));
        return (bool) $this->dbRequest("UPDATE protocolos SET situacao = 4 WHERE id IN ($marcadores)", ...$ids);
    }

    protected function get_protocolos_abertos() {

        /**
         * Pega os protocolos em abertos para fazer a comparaçao e setar se estiver atrasado
         * (usado somente para a questao de setProtocolosAtrasados)
         */

        $sql =
        "SELECT id, servico, data_abertura
        FROM protocolos
        WHERE situacao = ?
        ";

        return $this->dbQuery($sql, 1);
    }

    public function get_hashh_usuario(string $senha) {
        $hashh = $this->dbQuery("SELECT hashh FROM user WHERE senha = ?", $senha);
        return empty($hashh) ? null : $hashh[0]["hashh"];
    }

    public function get_usuario(string $hashh) {
        $usuario = $this->dbQuery("SELECT nome AS usuario FROM user WHERE hashh = ?", $hashh);
        return empty($usuario) ? null : $usuario[0]["usuario"];
    }
}

?>
