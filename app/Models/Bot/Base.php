<?php

namespace App\Models\Bot;

class Base
{
    /**
     * All commands have parameters.
     *
     * @var array
     */
    protected $params;

    public function __construct(protected $request)
    {
        $this->params = $this->request->all();
    }
}
