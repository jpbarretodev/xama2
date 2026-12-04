<?php

require_once __DIR__ . "/asserts.php";
require_once __DIR__ . "/../utils/UtilsDb.php";
require_once __DIR__ . "/../database/connection.php";

$utilsDb = new UtilsDb(DataBaseConnection::getConnection());

function get_hashh() { // validado ok

    global $utilsDb;

    $esperado = "";

    Asserts::equals($esperado, $utilsDb->get_hashh_usuario(""));
}

function get_usuario() { // validado ok

    global $utilsDb;

    $esperado = "";

    Asserts::equals($esperado, $utilsDb->get_usuario(""));
}

get_usuario();