<?php

namespace App\Nova\Cards;

use Laravel\Nova\Card;
use Illuminate\Support\Facades\Redis;

class CooperativeScoring extends Card
{
    /**
     * The width of the card (1/3, 1/2, or full).
     *
     * @var string
     */
    public $width = 'full';

    /**
     * The agribusiness instance
     *
     * @var \App\Models\Agribusiness
     */
    protected $agribusiness;

    /**
     * Create a new card instance.
     *
     * @param  \App\Models\Agribusiness  $agribusiness
     * @return void
     */
    public function __construct($agribusiness = null)
    {
        parent::__construct();
        $this->agribusiness = $agribusiness;
    }

    /**
     * Get the component name for the element.
     *
     * @return string
     */
    public function component()
    {
        return 'cooperative-scoring';
    }

    /**
     * Get the data for the card
     *
     * @return array
     */
    public function jsonSerialize()
    {
        $scoringData = [];
        
        if ($this->agribusiness) {
            $redisKey = "scoring:coop:{$this->agribusiness->reference}";
            $data = Redis::get($redisKey);
            
            if ($data) {
                $scoringData = json_decode($data, true);
            }
        }

        return array_merge([
            'scoringData' => $scoringData,
            'agribusinessName' => $this->agribusiness ? $this->agribusiness->name : 'Unknown',
            'agribusinessReference' => $this->agribusiness ? $this->agribusiness->reference : 'Unknown',
        ], parent::jsonSerialize());
    }
}