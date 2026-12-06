<?php

//TODO: inserir as rotas de administrador

return [
    
    'POST /protocolo' => ['apiProtocolo', 'cadastrar'],

    'PUT /protocolo/setCustas' => ['apiProtocolo', 'setCustas'],
    'PUT /protocolo/setPagamento' => ['apiProtocolo', 'setPagamento'],
    'PUT /protocolo/setSituacao' => ['apiProtocolo', 'setSituacao'],
    'PUT /protocolo/upDescricao' => ['apiProtocolo', 'updateDescricao'],

    'GET /protocolo/buscar' => ['apiProtocolo', 'buscar'],
    'GET /protocolo/buscar/situacao' => ['apiProtocolo', 'buscarSituacao'],
    'GET /protocolo/buscar/todos' => ['apiAdmin', 'buscarTodos'],

]

?>