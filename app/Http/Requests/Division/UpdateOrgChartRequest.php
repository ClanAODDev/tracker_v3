<?php

namespace App\Http\Requests\Division;

use App\Services\Units\OrgChartEditor;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrgChartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'version'         => ['required', 'string'],
            'moves'           => ['present', 'array', 'max:' . OrgChartEditor::MAX_MOVES],
            'moves.*.guid'    => ['required', 'string'],
            'moves.*.unit_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return list<array{guid: string, unit_id: ?int}>
     */
    public function moves(): array
    {
        return array_map(fn (array $move) => [
            'guid'    => $move['guid'],
            'unit_id' => $move['unit_id'] === null ? null : (int) $move['unit_id'],
        ], $this->validated('moves'));
    }
}
