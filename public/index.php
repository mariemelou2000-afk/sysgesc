<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/config/demarrage.php';

$noyau = Kernel::depuisEnvironnement();
$requete = Request::createFromGlobals();
$reponse = $noyau->handle($requete);
$reponse->send();
$noyau->terminate($requete, $reponse);
