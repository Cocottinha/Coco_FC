<?php

namespace App\Enums;

enum RoundStatus: string
{
    case ABERTA = 'aberta';
    case EM_ANDAMENTO = 'em_andamento';
    case ENCERRADA = 'encerrada';
}