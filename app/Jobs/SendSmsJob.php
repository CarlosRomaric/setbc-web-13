<?php


namespace App\Jobs;

use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Panelys\Sms\Facades\Sms;
//use Panelys\Sms\Sms;

class SendSmsJob implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var
     */
    public $contacts;

    /**
     * @var
     */
    public $content;

    /**
     * Create a new job instance.
     *
     * @param $contacts
     * @param $content
     */
    public function __construct($contacts, $content)
    {
        $this->contacts = $contacts;
        $this->content = $content;
    }

    /**
     * @throws Exception
     */
    public function handle()
    {
        try {
            Sms::send($this->contacts, $this->content);
            Log::info($this->contacts);
            Log::info($this->content);
        } catch (Exception $e) {
            Log::error($e->getMessage(), [
                'SMS JOB'
            ]);
        }
    }

}
