<?php

namespace App\Enums;

enum DocumentType: string
{
    case Regulation = 'regulation';
    case StudyGuide = 'study_guide';
    case Faq = 'faq';
}
