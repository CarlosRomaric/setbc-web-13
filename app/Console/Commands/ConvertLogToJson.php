<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Response\Elasticsearch;
class ConvertLogToJson extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'log:json';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $data = file_get_contents(storage_path('invalidate_sealed.json'));
        $data =json_decode($data);

        $result = [ 

        ];
        foreach ($data as $key=>$request) {
            $content = json_decode($request->content);
            if(isset($content->user))
            {
                if($content->user->email=="0709474347@setbc.ci")
                {
                    $uri = $content->uri;
                    var_dump($uri);
                }
            }

            if(empty($content->session))
            {
                unset($content->session);
            }
            if(empty($content->payload))
            {
                unset($content->payload);
            }  
            $content->response=json_encode($content->response);
         
            $content->created_at = $request->created_at;

        }



        return 0;
    }

    public function write($data)
    {
        $file = storage_path('logs_result.json'); // Specify the file name

        // Open the file in append mode
        $handle = fopen($file, 'a');

        // Check if file is successfully opened
        if ($handle) {
            // Write data to the file
            fwrite($handle, json_encode($data)."\n");

            // Close the file
            fclose($handle);
        } else {
            echo "Error opening the file.";
        }
    }

    // public function add_to_elastic($data)
    // {
    //     $client = ClientBuilder::create()
    //         ->setHosts(['http://127.0.0.1:9200'])
    //         ->setApiKey('T21LdEc0d0JiOW40eEJzcC0zbDk6X0tmNmZKYm5RVHFvUkxZVE9VWVROQQ==')
    //         ->build();

    //     $params = [
    //         'body' => [
    //             [
    //                 'index' => [
    //                     '_index' => 'telescope',
    //                     '_id' => '1',
    //                 ],
    //             ],
    //             $data
    //         ],
    //     ];

    //     $response = $client->bulk($params);
    //     echo $response->getStatusCode();
    //     echo (string) $response->getBody();
    // }

}
