<?php


namespace App\Jobs;

use App\Mail\RechargeRequestMail;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;


class SendRechargeRequestJob implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var
     */
    public $rechargeRequest;

    /**
     * Create a new job instance.
     *
     * @param $rechargeRequest
     */
    public function __construct($rechargeRequest)
    {
        $this->rechargeRequest = $rechargeRequest;
    }

    /**
     * @throws Exception
     */
    public function handle()
    {
    	try {
        	Mail::to('ekjd06@yahoo.fr')
         	->cc('i.fleifel@panelys.com')
            ->send(new RechargeRequestMail($this->rechargeRequest));
        } catch(Exception $e) {
         	Log::error($e->getMessage(), [
                'RECHARGE REQUEST JOB'
            ]);
        }
    }

}
