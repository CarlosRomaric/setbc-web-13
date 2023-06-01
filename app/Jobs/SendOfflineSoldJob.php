<?php


namespace App\Jobs;


use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;
use Panelys\Push\Facades\Push as PanelysPush;

class SendOfflineSoldJob implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $user;

    /**
     * SendOfflineSoldJob constructor.
     * @param $user
     */
    public function __construct($user)
    {
        $this->user = $user;
    }

    public function handle()
    {
        $redis = Redis::connection();
        $tpePhoneNumber = $redis->hget('delegates', $this->user->id);

        $data = PanelysPush::balanceByUsername($this->user->username_panelys);

        if ($data['success']) {
            $data = json_encode([
                'action' => 'sold',
                'value' => $data['data']['balance']
            ]);

            SendSmsJob::dispatch([$tpePhoneNumber], $data);
        }
    }

}
