<?php

namespace App\Http\Controllers\API;

use Exception;
use Carbon\Carbon;
use App\Models\Reclamation;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\API\ReclamationRequest;

class ReclamationController extends Controller
{
    /**
     * ReclamationController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Get reclamations for authenticated user
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $reclamations = Reclamation::query()
                ->with('agribusiness')
                ->when($request->user()->agribusiness_id, function ($query) use ($request) {
                    $query->where('agribusiness_id', $request->user()->agribusiness_id);
                })
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'status' => true,
                'data' => $reclamations,
                'message' => 'Reclamations retrieved successfully'
            ]);
        } catch (Exception $e) {
            Log::error('Error retrieving reclamations: ' . $e->getMessage());
            
            return response()->json([
                'status' => false,
                'message' => 'Error retrieving reclamations'
            ], 500);
        }
    }

    /**
     * Submit a new reclamation
     */
    public function store(ReclamationRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            
            // Generate unique reference
            $data['reference'] = 'REC-' . strtoupper(uniqid());
            $data['agribusiness_id'] = $request->user()->agribusiness_id;
            $data['statut'] = 'pending';
            $data['canal'] = 'mobile_app';
            
            // Handle file attachment if present
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $filename = time() . '_' . $file->getClientOriginalName();
                $path = $file->storeAs('reclamations', $filename, 'public');
                $data['attachment'] = $path;
            }

            $reclamation = Reclamation::create($data);

            // Load relationships for response
            $reclamation->load('agribusiness');

            Log::info('Reclamation created successfully', [
                'reclamation_id' => $reclamation->id,
                'user_id' => $request->user()->id
            ]);

            return response()->json([
                'status' => true,
                'data' => $reclamation,
                'message' => 'Reclamation submitted successfully'
            ], 201);

        } catch (Exception $e) {
            Log::error('Error creating reclamation: ' . $e->getMessage());
            
            return response()->json([
                'status' => false,
                'message' => 'Error submitting reclamation'
            ], 500);
        }
    }

    /**
     * Get specific reclamation details
     */
    public function show(Request $request, $id): JsonResponse
    {
        try {
            $reclamation = Reclamation::with('agribusiness')
                ->when($request->user()->agribusiness_id, function ($query) use ($request) {
                    $query->where('agribusiness_id', $request->user()->agribusiness_id);
                })
                ->findOrFail($id);

            return response()->json([
                'status' => true,
                'data' => $reclamation,
                'message' => 'Reclamation details retrieved successfully'
            ]);

        } catch (Exception $e) {
            Log::error('Error retrieving reclamation: ' . $e->getMessage());
            
            return response()->json([
                'status' => false,
                'message' => 'Reclamation not found'
            ], 404);
        }
    }

    /**
     * Get reclamation types
     */
    public function types(): JsonResponse
    {
        $types = [
            'payment_issue' => 'Problème de paiement',
            'transaction_dispute' => 'Contestation de transaction', 
            'product_quality' => 'Qualité du produit',
            'pricing_issue' => 'Problème de prix',
            'service_complaint' => 'Plainte sur le service',
            'technical_issue' => 'Problème technique',
            'other' => 'Autre'
        ];

        return response()->json([
            'status' => true,
            'data' => $types,
            'message' => 'Reclamation types retrieved successfully'
        ]);
    }
}