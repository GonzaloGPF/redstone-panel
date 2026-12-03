<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PlayerFilter extends Filter
{
    /** @var array<int, string> */
    public $relations = [];

    protected array $searchable = ['name'];

    /**
     * The xuid identifies the player in Xbox: it is not filtered nor sorted by.
     *
     * @var array<int, string>
     */
    protected array $privateColumns = ['xuid'];

    /**
     * The players that are a user of the panel, or the ones that are not.
     *
     * @param  mixed  $value
     * @return Builder<Model>
     */
    public function linked($value): Builder
    {
        $this->nullable('user_id', $value);

        return $this->query;
    }
}
