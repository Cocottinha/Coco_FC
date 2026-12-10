<?php

namespace App\Enums;

enum PlayerStatus: string
{
    case PROVAVEL = 'provavel';
    case DUVIDA = 'duvida';
    case SUSPENSO = 'suspenso';
    case CONTUNDIDO = 'contundido';
    case NULO = 'nulo';
}