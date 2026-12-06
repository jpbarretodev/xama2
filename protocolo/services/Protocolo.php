<?php

require_once __DIR__ . "/../../utils/Utils.php";
require_once __DIR__ . "/../../database/connection.php";
require_once __DIR__ . "/../../repository/RequestsProtocolo.php";

class Protocolo {

    private function requests(): RequestsProtocolo {
        return new RequestsProtocolo(DataBaseConnection::getConnection());
    }

    private function utils_database(): UtilsDb {
        return new UtilsDb(DataBaseConnection::getConnection());
    }

    public function setProtocolo(
    array $apresentanteDocumento,
    string $servico,
    string $descricao,
    string $custas,
    int $pagamento,
    string $responsavel): mixed {

        if (!array_key_exists($servico, Utils::SERVICOS) || empty($apresentanteDocumento)) return false;
        $data = new DateTime("now", new DateTimeZone('America/Manaus'));

        $data_hora_abertura = Utils::date_to_string($data, 5);
        $totalProtocolosResponsavel = $this->utils_database()->get_total_protocolos_responsavel($responsavel);
        $codigoProtocolo = Utils::set_codigo_protocolo($totalProtocolosResponsavel, $servico, $data);

        $servico = Utils::SERVICOS[$servico];

        return $this->requests()->safeSetProtocolo(
            $codigoProtocolo,
            $servico,
            $apresentanteDocumento,
            $data_hora_abertura,
            $descricao,
            $custas,
            $pagamento,
            $responsavel);
    }

    public function getProtocolo(string $codigoProtocolo, string $responsavel): array {

        $linhas = $this->requests()->safeGetProtocolo($codigoProtocolo, $responsavel);
        if (empty($linhas)) return [];

        $protocolo_encontrado = $linhas[0];
        $protocolo_encontrado["situacao"] = Utils::get_situacao((int) $protocolo_encontrado["situacao"]);
        $protocolo_encontrado["pagamento"] = Utils::get_pagamento((int) $protocolo_encontrado["pagamento"]);
        $protocolo_encontrado["data_abertura"] = Utils::date_to_string(new DateTime($protocolo_encontrado["data_abertura"]), 2);

        $protocolo_encontrado["apresentantes"] = array_map(static fn($linha) => [
            "nome" => $linha["apresentante_nome"],
            "documento" => $linha["apresentante_documento"]
        ], $linhas); // necessario para agrupar os apresentantes em uma requisiçao so
        
        unset($protocolo_encontrado["apresentante_nome"], $protocolo_encontrado["apresentante_documento"]);

        return $protocolo_encontrado;

    }

    public function getProtocoloSituacao(string $situacao, string $responsavel): array {

        /**
         * Funcao que deve ser chamada para alternar entre as tabelas do menu principal
         */

        $protocolos =  $this->requests()->safeGetProtocoloSituacao($situacao, $responsavel);

        foreach($protocolos as &$protocolo) {
            // ALTERAÇÃO: usa o formatador central também na listagem por situação.
            $protocolo["data_abertura"] = Utils::date_to_string(new DateTime($protocolo["data_abertura"]), 1);
            $protocolo["situacao"] = Utils::get_situacao($protocolo["situacao"]);
        }

        unset($protocolo);

        return $protocolos;
    }

    public function updateSituacao(string $codigoProtocolo, string $responsavel, mixed $situacao): bool {

        $situacao = (int) $situacao;

        if(!in_array($situacao, [1, 2, 3, 4])) return false;

        return $this->requests()->safeUpdateSituacao($codigoProtocolo , $responsavel, $situacao); // bool em int
    }

    public function updateCustas(string $codigoProtocolo, string $responsavel, string $custas): bool {

        $custas = floatval($custas);
        return $this->requests()->safeUpdateCustas($codigoProtocolo, $responsavel, $custas);
    }

    public function updatePagamento(string $codigoProtocolo, string $responsavel, string $pago) {

        $pago = (int) $pago;

        if(!in_array($pago, [0, 1])) return false;

        return $this->requests()->safeUpdatePagamento($codigoProtocolo, $responsavel, $pago);
    }

    // ALTERAÇÃO: valida cada campo uma vez e rejeita descrição vazia antes de atualizar.
    public function updateDescricao(string $codigoProtocolo, string $responsavel, string $descricao): bool {
        $descricao = trim($descricao);
        if ($codigoProtocolo === "" || $responsavel === "" || $descricao === "") return false;
        return (bool) $this->requests()->safeUpdateDescricao($codigoProtocolo, $responsavel, $descricao);
    }

    public function setProtocolosAtrasados() {
        return $this->requests()->safeSetProtocolosAtrasados();
    }
}

?>
