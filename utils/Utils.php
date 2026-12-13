<?php

class Utils
{
    public const SERVICOS = [
        "CERT"  => "Certidão",
        "INVNT" => "Inventário",
        "OFIC"  => "Ofício",
        "REGAV" => "Registro/Averbação",
        "CMPVD" => "Compra e Venda",
        "DOAC"  => "Doação",
        "NOTIF" => "Notificação",
        "ATEST" => "Ata/Estatuto",
        "ADJUD" => "Adjudicação",
        "USUC"  => "Usucapião",
        "CCB"   => "Cédula de Crédito Bancário",
        "BXCAN" => "Baixa/Cancelamento",
        "TITDF" => "Título Definitivo",
        "RETIF" => "Retificação",
        "ALFID" => "Alienação Fiduciária",
        "OUTR"  => "Outros",
    ];

    private const PRAZOS_POR_SERVICO = [
        "Certidão"                    => 5,
        "Inventário"                  => 10,
        "Ofício"                      => 5,
        "Registro/Averbação"          => 10,
        "Compra e Venda"              => 5,
        "Doação"                      => 10,
        "Notificação"                 => 15,
        "Ata/Estatuto"                => 10,
        "Adjudicação"                 => 10,
        "Usucapião"                   => 10,
        "Cédula de Crédito Bancário"  => 15,
        "Baixa/Cancelamento"          => 5,
        "Título Definitivo"           => 10,
        "Retificação"                 => 10,
        "Alienação Fiduciária"        => 15,
        "Outros"                      => 10,
    ];

    private static function calcularDataLimite(string $dataAbertura, int $diasUteis): DateTime
    {
        $data = new DateTime($dataAbertura, new DateTimeZone('America/Manaus'));
        $ano = $data->format('Y');

        $feriados = [
            "$ano-01-01", "$ano-04-21", "$ano-05-01", "$ano-07-16",
            "$ano-09-05", "$ano-09-07", "$ano-10-12", "$ano-10-15",
            "$ano-11-02", "$ano-11-15", "$ano-11-20", "$ano-12-08", "$ano-12-25",
        ];

        $adicionados = 0;
        while ($adicionados < $diasUteis) {
            $data->modify('+1 day');

            if ($data->format('Y') !== $ano) {
                $ano = $data->format('Y');
                $feriados[] = "$ano-01-01";
            }

            if ((int)$data->format('N') < 6 && !in_array($data->format('Y-m-d'), $feriados)) {
                $adicionados++;
            }
        }

        return $data->setTime(23, 59, 59);
    }

    /**
     * Recebe a lista de tríades vinda do banco e retorna APENAS o array limpo de IDs atrasados
     */
    public static function filtrarIdsAtrasados(array $protocolos): array
    {
        $hoje = new DateTime('now', new DateTimeZone('America/Manaus'));

        $atrasados = array_filter($protocolos, function (array $item) use ($hoje): bool {
            $diasPrazo = self::PRAZOS_POR_SERVICO[trim($item['servico'])] ?? 10;
            $dataLimite = self::calcularDataLimite($item['data_abertura'], $diasPrazo);

            return $hoje > $dataLimite;
        });

        // 2. Extrai somente a coluna 'id' convertida para inteiro: [12, 45, 89]
        return array_map('intval', array_column($atrasados, 'id'));
    }

    public static function date_to_string(DateTime $date, ?int $modify = null): mixed {

        switch ($modify) {

            case 1:
                return $date->format("d/m/Y");
            
            case 2:
                return $date->format("d/m/Y H:i");

            case 3:
                return $date->format("Y-m-d");

            case 4: 
                return $date;

            case 5:
                return $date->format("Y-m-d H:i:s");

            default:
                return $date->format("dmY");
        }
    }

    public static function compactar_array(array $array): array {
    if (empty($array)) {
        return [];
    }

    return array_merge(...array_map('array_values', $array));
}


    public static function set_codigo_protocolo(int $total_protocolos_abertos, string $servico, DateTime $data) {
                
        $dados = [$servico, self::date_to_string($data), $total_protocolos_abertos];
        return implode("", $dados);

    }

    public static function get_nome_servico(string $servico): mixed {
        return array_key_exists($servico, self::SERVICOS)
        ? self::SERVICOS[$servico]
        : null;
    }

    public static function get_situacao(int $situacao): mixed {
        
        switch($situacao) {
            
            case 1:
                return "Em aberto";

            case 2:
                return "Concluído";

            case 3:
                return "Cancelado";

            case 4:
                return "Atrasado";

            case 5: 
                return "Aguardando Pagamento";

            default:
                return null;
        }
    }

    public static function get_pagamento(int $pagamento_valor) {
        switch($pagamento_valor) {
            case 0:
                return "Não pago";
            case 1:
                return "Pago";
            case 2:
                return "Isento";
            default:
                return "Erro";
        }
    }
}

?>
