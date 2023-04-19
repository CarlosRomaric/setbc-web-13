<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class FarmerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'identifier' => $this->identifier,
            'agribusiness' => $this->agribusiness,
            'lastname' => $this->lastname,
            'firstname' => $this->firstname,
            'civility' => $this->civility,
            'phone' => $this->phone,
            'birth_place' => $this->birth_place,
            'birthday' => Carbon::parse($this->birthday)->format('d/m/Y'),
            'residence' => $this->residence,
            'delegation' => $this->delegation,
            'departement' => $this->departement,
            'picture' => $this->picture,
            'created_at' => Carbon::parse($this->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => Carbon::parse($this->updated_at)->format('Y-m-d H:i:s')
        ];
    }
}
