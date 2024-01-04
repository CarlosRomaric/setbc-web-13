<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class FixFormulaire extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'formulaire:fix';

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
        $data = file_get_contents(storage_path('formulaire.json'));
        $data =json_decode($data);
        $step_1 = [];
        $step_2 = [];
        foreach ($data as $request) {
            $content = json_decode($request->content);

            $key = $content->headers->{"x-real-ip"};
            if($content->uri=="/signup-step-1")
            {
                $step_1[$key]=$content;
            }elseif($content->uri=="/signup-step-2"){
                $step_2[$key]=$content;
            }
        }

        $final_data = [];
        $code_500_counter = 0;
        foreach($step_2 as $key=>$content)
        {

            try {
                if($content->response_status == 500)
                {
                    $code_500_counter = $code_500_counter + 1;
                    var_dump("code 500: ".$key);
                    $step_1_data = $step_1[$key];
                    $step_1_data = $step_1_data->payload;
                    
                    $obj = [];
                    $obj['matricule']=$step_1_data->matricule;
                    $obj['name']=$step_1_data->name;
                    $obj['sigle']=$step_1_data->sigle;
                    $obj['delegation_id']=$step_1_data->delegation_id;
                    $obj['departement']=$step_1_data->departement;
                    $obj['sous_prefecture']=$step_1_data->sous_prefecture;
                    $obj['area']=$step_1_data->area;
                    $obj['address']=$step_1_data->address;
                    $obj['certification_id']=$step_1_data->certification_id;
                    $obj['choice_bank']=$step_1_data->choice_bank;
                    $obj['sections_number']=$step_1_data->sections_number;
                    $obj['producers_number']=$step_1_data->producers_number;
                    $obj['delegue_number']=$step_1_data->delegue_number;
                    $obj['photo_commercial_register']=$step_1_data->photo_commercial_register;
                    $obj['photo_dfe']=$step_1_data->photo_dfe;
                    $obj['producers_file']=$step_1_data->producers_file;
                    $step_2_data = $content->payload;
                    $obj['name_pca']=$step_2_data->name_pca;
                    $obj['firstname_pca']=$step_2_data->firstname_pca;
                    $obj['phone_pca']=$step_2_data->phone_pca;
                    $obj['email_pca']=$step_2_data->email_pca;
                    $obj['type_piece_pca']=$step_2_data->type_piece_pca;
                    $obj['managerfistname']=$step_2_data->managerfistname;
                    $obj['managerlastname']=$step_2_data->managerlastname;
                    $obj['email']=$step_2_data->email;
                    $obj['phone']=$step_2_data->phone;
                    $obj['type_piece_gerant']=$step_2_data->type_piece_gerant;
                    $obj['managerAndFocalPoint']= isset($step_2_data->managerAndFocalPoint) ? $step_2_data->managerAndFocalPoint : "on" ;
                    $obj['deleguelastname']=$step_2_data->deleguelastname;
                    $obj['deleguefirstname']=$step_2_data->deleguefirstname;
                    $obj['deleguecontact']=$step_2_data->deleguecontact;
                    $obj['delegueemail']=$step_2_data->delegueemail;
                    $obj['type_piece_delegue']=$step_2_data->type_piece_delegue;
                    $obj['picture_front_identity_document_pca']=$step_2_data->picture_front_identity_document_pca;
                    $obj['picture_back_identity_document_pca']=isset($step_2_data->picture_back_identity_document_pca)? $step_2_data->picture_back_identity_document_pca:'';
                    $obj['portrait_photo_manager']=isset($step_2_data->portrait_photo_manager)? $step_2_data->portrait_photo_manager:'';
                    $obj['picture_front_identity_document_manager']=$step_2_data->picture_front_identity_document_manager;
                    $obj['picture_back_identity_document_manager']=$step_2_data->picture_back_identity_document_manager;
        
                    array_push($final_data,$obj);
                }


            } catch (\Throwable $th) {
                var_dump($th->getMessage());
                var_dump("Error with ip: ".$key);
            }

        }
        file_put_contents(storage_path('formulaire_array.json'),json_encode($final_data));


        return 0;
    }
}
