<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Rechargement;
use Carbon\Carbon;

class WebhookController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }


    public function index(Request $request)
    {
        switch ($request->eventId) {
            case 'coop.lock':
                return $this->coopLock($request);
                break;
            case 'coop.unlock':
                return $this->coopUnlock($request);
                break;
            case 'delg.lock':
                return $this->delegueLock($request);
                break;
            case 'delg.unlock':
                return $this->delegueUnlock($request);
                break;
            case 'coop.bank_deposit_validated':
                return $this->updateBankDepositStatus($request);
                break;
            default:
                return $this->eventNotFound();
                break;
        }
    }

    public function eventNotFound()
    {
        return response()->json([
            'status' => false,
            'message' => 'Event Id not found.'
        ]);
    }

    public function coopLock(Request $request)
    {
        $pos_id = $request['object']['contact'];
        $agribusienss = Agribusiness::where('phone', $pos_id)->get()->first();
        if (!is_null($agribusienss)) {
            $users = $agribusienss->users;
            foreach ($users as $user) {
                $user->disable();
            }

            $message = count($users) . ' users were disabled';
            return response()->json([
                'status' => true,
                'message' => $message
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'Agribusiness not foud'
            ]);
        }
    }

    public function coopUnlock(Request $request)
    {
        $pos_id = $request['object']['contact'];
        $agribusienss = Agribusiness::where('phone', $pos_id)->get()->first();
        if (!is_null($agribusienss)) {
            $users = $agribusienss->users;
            foreach ($users as $user) {
                $user->enable();
            }

            $message = count($users) . ' users were enabled';
            return response()->json([
                'status' => true,
                'message' => $message
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'Agribusiness not foud'
            ]);
        }
    }

    public function delegueLock(Request $request)
    {
        $username = $request['object']['username'];
        $user = User::where('username_panelys', $username)->get()->first();
        if (!is_null($user)) {
            $user->disable();
            return response()->json([
                'status' => true,
                'message' => 'User was locked'
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ]);
        }
    }

    public function delegueUnlock(Request $request)
    {
        $username = $request['object']['username'];
        $user = User::where('username_panelys', $username)->get()->first();
        if (!is_null($user)) {
            $user->enable();
            return response()->json([
                'status' => true,
                'message' => 'User was unlocked'
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ]);
        }
    }

    public function updateBankDepositStatus(Request $request)
    {
        $reference = $request['object']['reference'];
        $status = $request['object']['status'];
        $rechargement = Rechargement::where('reference', $reference)->get()->first();
        if (!is_null($rechargement)) {
            if ($status == 'TOP UP DONE') {
                $rechargement->status = 'TOP UP DONE';
                $rechargement->updated_at = Carbon::now()->format('Ymd H:i');
                $rechargement->save();
            } else {
                $rechargement->status = 'TOP UP FAILED';
                $rechargement->updated_at = Carbon::now()->format('Ymd H:i');
                $rechargement->save();
            }
            return response()->json([
                'status' => true,
                'message' => 'Chargement status updated'
            ]);
        } else {
            return response()->json([
                'status' => false,
                'message' => 'Chargement not found'
            ]);
        }
    }

}
