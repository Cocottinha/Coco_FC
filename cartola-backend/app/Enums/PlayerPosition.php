<?php

namespace App\Enums;

enum PlayerPosition: string
{
    case GOL = 'GOL'; // Goleiro
    case LAT = 'LAT'; // Lateral
    case ZAG = 'ZAG'; // Zagueiro
    case MEI = 'MEI'; // Meia
    case ATA = 'ATA'; // Atacante
    case TEC = 'TEC'; // Técnico
}