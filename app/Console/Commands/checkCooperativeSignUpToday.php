<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AgribusinessSign;
use App\Models\User;

use File;

class checkCooperativeSignUpToday extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cooperative:check';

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


    public function getPhoto($path,$obj)
    {
        $folder_path = storage_path($path);
        $photo_array = [];
        $photo_files = File::allFiles($folder_path);
        foreach ($photo_files as $file) {
            $size = File::size($file)/1000 . 'KB';
            $photo_array[$size]=$file->getRelativePathname();
        }

        $file_size = $obj->size;
        if(isset($photo_files[$file_size]))
        {
            return $photo_files[$file_size];
        }else{
            return "";
        }
    }


    public function handle()
    {

        $cooperatives = [];
        $raw_data = json_decode(file_get_contents(storage_path('signupCooperative.json')));
        $step_2_data = json_decode(file_get_contents(storage_path('cooperativeStep2.json')));
        $final_array = [];
        foreach($raw_data as $data)
        {
            $content = json_decode($data->content);
            $ip = $content->headers->{"x-real-ip"};
            $content = $content->payload;
            $cooperatives[$ip]['step1'] = $content;
        }

        foreach($step_2_data as $data)
        {
            $content = json_decode($data->content);
            $ip = $content->headers->{"x-real-ip"};
            $content = $content->payload;
            $cooperatives[$ip]['step2'] = $content;
        }

        foreach($cooperatives as $cooperative)
        {
            if(isset($cooperative['step1']) && (isset($cooperative['step1']->matricule)) && !is_null($cooperative['step1']->matricule) && isset($cooperative['step2']) && !empty($cooperative['step2']) )
            {
                $agri = AgribusinessSign::where('matricule',$cooperative['step1']->matricule)->get()->first();
                if(is_null($agri))
                {
                    $request = new AgribusinessSign();
                    $request->name = $cooperative['step1']->name;
                    $request->matricule = $cooperative['step1']->matricule;
                    $request->sigle = $cooperative['step1']->sigle;
                    $request->delegation_id = $cooperative['step1']->delegation_id;
                    $request->departement = $cooperative['step1']->departement;
                    $request->sous_prefecture = $cooperative['step1']->sous_prefecture;
                    $request->area = $cooperative['step1']->area;
                    $request->address = $cooperative['step1']->address;
                    $request->certification_id = json_encode($cooperative['step1']->certification_id);
                    $request->choice_bank = json_encode($cooperative['step1']->choice_bank);
                    $request->sections_number = $cooperative['step1']->sections_number;
                    $request->delegue_number = $cooperative['step1']->delegue_number;
                    $request->producers_number = $cooperative['step1']->producers_number;
                    $request->photo_commercial_register = $this->getPhoto('app/public/commercial-register',$cooperative['step1']->photo_commercial_register);
                    $request->photo_dfe = $this->getPhoto('app/public/dfe',$cooperative['step1']->photo_dfe);
                    $request->producers_file = isset($cooperative['step1']->producers_file)? $this->getPhoto('app/public/fichier-producteurs',$cooperative['step1']->producers_file):"";
                    $request->name_pca = $cooperative['step2']->name_pca;
                    $request->firstname_pca = $cooperative['step2']->firstname_pca;
                    $request->email_pca = $cooperative['step2']->email_pca;
                    $request->phone_pca = str_replace(" ","",$cooperative['step2']->phone_pca);
                    $request->managerfistname = $cooperative['step2']->managerfistname;
                    $request->managerlastname = $cooperative['step2']->managerlastname;
                    $request->email = $cooperative['step2']->email;
                    $request->phone = str_replace(" ","",$cooperative['step2']->phone);
                    $request->type_piece_gerant = $cooperative['step2']->type_piece_gerant;
                    $request->deleguelastname = $cooperative['step2']->deleguelastname;
                    $request->deleguefirstname = $cooperative['step2']->deleguefirstname;
                    $request->delegueemail = $cooperative['step2']->delegueemail;
                    $request->deleguecontact = $cooperative['step2']->deleguecontact;
                    $request->type_piece_delegue = $cooperative['step2']->type_piece_delegue;
                    $request->picture_front_identity_document_pca = isset($cooperative['step2']->picture_front_identity_document_pca) ? $this->getPhoto('app/public/piece-recto-identite-pca',$cooperative['step2']->picture_front_identity_document_pca):"";
                    $request->portrait_photo_manager = isset($cooperative['step2']->portrait_photo_manager) ? $this->getPhoto('app/public/photo-portrait-manager',$cooperative['step2']->portrait_photo_manager):"";
                    $request->picture_front_identity_document_manager = isset($cooperative['step2']->picture_front_identity_document_manager)? $this->getPhoto('app/public/piece-recto-identite-manager',$cooperative['step2']->picture_front_identity_document_manager):"";
                    $request->save();
                    $user = new User();
                    $user_token = $user->getToken();
                    $result = $request->post($user_token,$request);
                    var_dump($result);
                    array_push($final_array,$cooperative);
                }
            }
        }
        dd($final_array);
        
        return 0;
    }
}

