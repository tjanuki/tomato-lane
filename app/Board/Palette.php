<?php

namespace App\Board;

use App\Enums\TaskColor;
use App\Models\Project;
use Illuminate\Support\Collection;

/** The card colours as the pages need them, under the user's project names. */
class Palette
{
    /**
     * @param  Collection<int, Project>  $projects
     * @return array<string, array{bg: string, dot: string, text: string, project: string|null, isDefault: bool}>
     */
    public static function of(Collection $projects): array
    {
        $byColor = $projects->keyBy(fn (Project $project) => $project->color->value);
        $palette = [];

        foreach (TaskColor::cases() as $color) {
            $project = $byColor->get($color->value);
            $palette[$color->value] = [
                ...$color->tint(),
                'project' => $project?->name,
                'isDefault' => $project->is_default ?? false,
            ];
        }

        return $palette;
    }
}
