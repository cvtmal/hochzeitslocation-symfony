<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * What the invited person does at weddings (S30); from #98 on it decides which questions are shown.
 */
enum Profession: string
{
    case DjMusic = 'dj_music';
    case PhotoVideo = 'photo_video';
    case Officiant = 'officiant';
    case PlanningCateringDecor = 'planning_catering_decor';
    case Other = 'other';
}
