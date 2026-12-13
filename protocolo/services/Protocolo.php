<?php

require_once __DIR__ . "/../../utils/Utils.php";
require_once __DIR__ . "/../../database/connection.php";
require_once __DIR__ . "/../../repository/RequestsProtocolo.php";

class Protocolo {

    // ALTERAÇÃO: validação central dos apresentantes antes de iniciar qualquer gravação.
    private function validarApresentantes(array $apresentantes): bool {
        if (empty($apresentantes)) return false;

        foreach ($apresentantes as $apresentante) {
            if (!is_array($apresentante)) return false;

            $nome = trim((string) ($apresentante["nome"] ?? ""));
            $documento = $apresentante["documento"] ?? null;
            if ($nome === "" || mb_strlen($nome, "UTF-8") > 100) return false;
            if ($documento !== null && !is_scalar($documento)) return false;
            if ($documento !== null && mb_strlen(trim((string) $documento), "UTF-8") > 20) return false;
        }

        return true;
    }

    // ALTERAÇÃO: limita descrição e custas aos formatos aceitos pelos campos do banco.
    private function validarDescricao(string $descricao): bool {
        $descricao = trim($descricao);
        return $descricao !== "" && mb_strlen($descricao, "UTF-8") <= 200;
    }

    private function validarCustas(string $custas): bool {
        if (!preg_match('/^(?:\\d+(?:\\.\\d{1,2})?|\\.\\d{1,2})$/D', $custas)) return false;
        return (float) $custas <= 99999999.99;
    }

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
    mixed $pagamento,
    string $responsavel): mixed {

        // ALTERAÇÃO: rejeita dados que excederiam as colunas ou violariam regras do formulário.
        if (!array_key_exists($servico, Utils::SERVICOS) ||
            !$this->validarApresentantes($apresentanteDocumento) ||
            !$this->validarDescricao($descricao) ||
            !$this->validarCustas($custas) ||
            !in_array($pagamento, [0, 1, 2, "0", "1", "2"], true)) return false;

        // ALTERAÇÃO: normaliza os apresentantes para gravar nomes sem espaços nas extremidades.
        foreach ($apresentanteDocumento as &$apresentante) {
            $apresentante["nome"] = trim((string) $apresentante["nome"]);
            if (isset($apresentante["documento"])) {
                $apresentante["documento"] = trim((string) $apresentante["documento"]);
                if ($apresentante["documento"] === "") $apresentante["documento"] = null;
            }
        }
        unset($apresentante);

        // ALTERAÇÃO: padroniza os campos numéricos antes de enviá-los ao repositório.
        $descricao = trim($descricao);
        $custas = number_format((float) $custas, 2, ".", "");
        $pagamento = (int) $pagamento;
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

    public function updateSituacao(string $codigoProtocolo, string $responsavel, int $situacao): bool {

        $situacao = (int) $situacao;

        if(!in_array($situacao, [2, 3, 4])) return false;
        

        if($situacao === 2) {
            if(((int)$this->requests()->safeGetSituacaoPagamentoProtocolo($codigoProtocolo, $responsavel)[0]["pagamento"]) === 0) {
                return $this->requests()->safeUpdateSituacao($codigoProtocolo, $responsavel, 5);
            }
        }

        return $this->requests()->safeUpdateSituacao($codigoProtocolo, $responsavel, $situacao);
    }

    public function updateCustas(string $codigoProtocolo, string $responsavel, string $custas): bool {

        // ALTERAÇÃO: impede que texto inválido vire zero e rejeita valor negativo ou fora do DECIMAL.
        if (!$this->validarCustas($custas)) return false;
        return $this->requests()->safeUpdateCustas($codigoProtocolo, $responsavel, (float) $custas);
    }

    public function updatePagamento(string $codigoProtocolo, string $responsavel, mixed $pago) {

        // ALTERAÇÃO: valida 0 e 1 sem aceitar conversões permissivas de outros valores.
        if (!in_array($pago, [1, 2, "1", "2"], true)) return false;
        $pago = (int) $pago;
        $situacao_do_protocolo = (int) $this->requests()->safeGetSituacaoDoProtocolo($codigoProtocolo, $responsavel);

        if($situacao_do_protocolo === 5) {
            if($pago === 1) {
                return $this->requests()->concluirAguardandoPagamento($codigoProtocolo, $responsavel);
            }
        }

        return $this->requests()->safeUpdatePagamento($codigoProtocolo, $responsavel, $pago);
    }

    // ALTERAÇÃO: valida cada campo uma vez e rejeita descrição vazia antes de atualizar.
    public function updateDescricao(string $codigoProtocolo, string $responsavel, string $descricao): bool {
        $descricao = trim($descricao);
        // ALTERAÇÃO: mantém a edição dentro do limite de 200 caracteres da coluna.
        if ($codigoProtocolo === "" || $responsavel === "" || !$this->validarDescricao($descricao)) return false;
        return (bool) $this->requests()->safeUpdateDescricao($codigoProtocolo, $responsavel, $descricao);
    }

    public function setProtocolosAtrasados() {
        return $this->requests()->registrarExecucaoSetProtocolosAtrasados();
    }

}

?>
