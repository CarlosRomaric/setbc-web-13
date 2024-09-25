<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\Rechargement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mail;
use App\Jobs\SendSmsJob;

class RechargementController extends Controller
{

    /**
     * RechargementController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	public function updateStatus(Request $request) 
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        } 

        if(!is_null($request->reference) && $request->reference != "")
        {
            $rechargement = Rechargement::where('reference', '=', $request->get('reference'))->first();
            if (is_null($rechargement)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cette reférence est inexistante."
                ], 400);
            }
            $user = User::find($rechargement->user_id)->get()->first();
            $agribusiness = $user->agribusiness;

            $rechargement->update([
                'status' => $request->get('status'),
                'type'=>'BANQUE',
                'visible'=>1
            ]);

            $data = [
                'amount'=>$rechargement->amount,
                'status'=>$request->get('status'),
                'date' => Carbon::now()->format('d/m/Y H:i'),
                'cooperative_name'=>$agribusiness->name,
                'matricule' => $agribusiness->reference,
                'phone'=>$agribusiness->phone,
                'delegation'=>$agribusiness->delegation->delegation_name
            ];

            $emails = [
                'i.fleifel@panelys.com',
                's.ehui@panelys.com',
                'e.botcheme@panelys.com',
                'a.nadou@panelys.com',
                'jp.dougrou@panelys.com',
                'agbozia@panelys.com'

            ];

            $agri_business = $rechargement->user->agribusiness;
            array_push($emails,$agri_business->email);

            $admins = $agri_business->users()->whereIn('type',['COOPERATIVE-SUPERVISEUR','COOPERATIVE'])->get(['email']);

            Mail::send('emails.others.confirmation_rechargement_coop',["data" => $data], function($message) use ($data,$emails) {
                $message->to($emails)->subject("Confirmation de rechargement");
            });

            return response()->json([
            	'success' => true,
            	'message' => "Modification du status du rechargement a été effectuée avec succès."
            ], 200);

        }else{
            
            if(isset($request->pos_id))
            { 
                $agribusiness = Agribusiness::where('pos_id',$request->pos_id)->get()->first();
                $rechargement = new Rechargement();
                $rechargement->reference = $request->transaction_id;
                $rechargement->user_id = User::where('agribusiness_id',$agribusiness->id)->where('type','cooperative')->get()->first()->id;
                $rechargement->autor = (isset($request->phoneNumber)) ? $request->phoneNumber: $request->pos_id;
                $rechargement->date = $request->date;
                $rechargement->title = "Rechargement Par Dealer";
                $rechargement->amount = $request->amount;
                $rechargement->supply_amount = $request->amount;
                $rechargement->status = $request->status;
                $rechargement->type = 'POS';
                $rechargement->pj = "Rechargement Par Dealer";
                $rechargement->save();

                $emails = [
                'i.fleifel@panelys.com',
                's.ehui@panelys.com',
                'e.botcheme@panelys.com',
                'a.nadou@panelys.com',
                'jp.dougrou@panelys.com',
                'agbozia@panelys.com'
                ];
    
                $agri_business = $rechargement->user->agribusiness;
                array_push($emails,$agri_business->email);
    
                $admins = $agri_business->users()->whereIn('type',['COOPERATIVE-SUPERVISEUR','COOPERATIVE'])->get(['email']);
                $data = $request->toArray();
                $data['delegation']=$agri_business->delegation->delegation_name;
                $data['phone']=$agri_business->phone;
                $data['date'] = Carbon::now()->format('d/m/Y H:i');

                $data['matricule']=$agri_business->reference;
                $data['cooperative_name']=$agri_business->name;

                Mail::send('emails.others.confirmation_rechargement_coop',["data" => $data], function($message) use ($data,$emails) {
                    $message->to($emails)->subject("Confirmation de rechargement");
                });


                $addresses = [$agri_business->phone,'0710245525',];
                $date = Carbon::now()->format('d/m/Y H:i');

                $content = "SETBC | Vous avez reçu un rechargement de ".$request->amount." FCFA.  ";
                SendSmsJob::dispatch($addresses, $content)->onQueue('sms');

                return response()->json([
                    'success' => true,
                    'message' => "Rechargement a été effectuée avec succès."
                ], 200);

                

            }else{
                return response()->json([
                    "code"=>400,
                    "message"=>"Invalid Request"
                ]);
            }


        }
        




    

    
    }
}