<?php

namespace App\Enums;

enum AIProvider: string
{
    case OLLAMA = 'OLLAMA';
    case GEMINI = 'GEMINI';
}
