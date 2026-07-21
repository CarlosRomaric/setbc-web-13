<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class FarmerPayoutResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $object = is_array($this->raw_response) ? ($this->raw_response['object'] ?? []) : [];

        return [
            'id' => $this->id,
            'partner_reference' => $this->partner_reference,
            'state' => $this->state,
            'state_label' => $this->stateLabel(),
            'matricule' => $this->matricule,
            'farmer' => $this->whenLoaded('farmer', function () {
                return [
                    'id' => $this->farmer->id,
                    'identifier' => $this->farmer->identifier,
                    'lastname' => $this->farmer->lastname,
                    'firstname' => $this->farmer->firstname,
                ];
            }),
            'delegue_id' => $this->delegue_id,
            'pos_id' => $this->pos_id,
            'deposit_amount' => $this->deposit_amount,
            'payout_amount' => $this->payout_amount,
            'receiver_prefix' => $this->receiver_prefix,
            'receiver_reference' => $this->receiver_reference,
            'gateway' => $this->gateway,
            'deposit_reference' => $this->deposit_reference,
            'payout_reference' => $this->payout_reference,
            'payout_retryable' => $this->payout_retryable,
            'deposit' => $object['deposit'] ?? null,
            'payout' => $object['payout'] ?? null,
            'panelys_code' => $this->panelys_code,
            'panelys_message' => $this->panelys_message,
            'attempts' => $this->attempts,
            'sent_at' => $this->sent_at ? Carbon::parse($this->sent_at)->format('Y-m-d H:i:s') : null,
            'last_checked_at' => $this->last_checked_at ? Carbon::parse($this->last_checked_at)->format('Y-m-d H:i:s') : null,
            'settled_at' => $this->settled_at ? Carbon::parse($this->settled_at)->format('Y-m-d H:i:s') : null,
            'created_at' => Carbon::parse($this->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => Carbon::parse($this->updated_at)->format('Y-m-d H:i:s'),
        ];
    }
}
