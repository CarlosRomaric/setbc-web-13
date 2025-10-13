<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class SupportTicketController extends Controller
{
    /**
     * Display a listing of tickets
     */
    public function index(Request $request)
    {
        try {
            $query = SupportTicket::with(['supportUser', 'attachments']);

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by call type
            if ($request->has('call_type')) {
                $query->where('call_type', $request->call_type);
            }

            // Filter by support user
            if ($request->has('support_user_id')) {
                $query->where('support_user_id', $request->support_user_id);
            }

            // Filter by phone number
            if ($request->has('phone_number')) {
                $query->where('phone_number', 'like', '%' . $request->phone_number . '%');
            }

            // Filter by date range
            if ($request->has('start_date')) {
                $query->whereDate('call_time', '>=', $request->start_date);
            }
            if ($request->has('end_date')) {
                $query->whereDate('call_time', '<=', $request->end_date);
            }

            // Sort
            $sortBy = $request->get('sort_by', 'call_time');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Paginate
            $perPage = $request->get('per_page', 15);
            $tickets = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $tickets,
            ], 200);

        } catch (\Exception $e) {
            Log::error('SupportTicket index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error retrieving tickets',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created ticket
     */
    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'id' => 'nullable|uuid', // Optional ID from mobile app for sync
                'call_type' => 'required|in:incoming,outgoing,missed',
                'phone_number' => 'required|string|max:255',
                'call_time' => 'required|date',
                'call_duration' => 'nullable|integer|min:0',
                'synced_at' => 'nullable|date',
                'fonction_appelant' => 'nullable|string|max:255',
                'cooperative' => 'nullable|string|max:255',
                'matricule' => 'nullable|string|max:255',
                'delegation_regionale' => 'nullable|string|max:255',
                'localite' => 'nullable|string|max:255',
                'domaine_resolution' => 'nullable|string|max:255',
                'canal_contact' => 'nullable|string|max:255',
                'motif_appel' => 'nullable|string',
                'notes' => 'nullable|string',
                'status' => 'nullable|in:pending,done',
                'attachments' => 'nullable|array',
                'attachments.*' => 'file|mimes:jpeg,png,jpg,gif,pdf,doc,docx|max:10240', // Max 10MB
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Check if ticket with this ID already exists (for sync from mobile)
            if ($request->has('id') && !empty($request->id)) {
                $existingTicket = SupportTicket::find($request->id);

                if ($existingTicket) {
                    // Ticket already exists, return it
                    $existingTicket->load(['supportUser', 'attachments']);

                    return response()->json([
                        'success' => true,
                        'message' => 'Ticket already exists',
                        'data' => $existingTicket,
                        'already_synced' => true
                    ], 200);
                }
            }

            // Create ticket with authenticated user as support_user_id
            $ticketData = $request->except(['attachments', 'support_user_id']);

            // Get authenticated user ID
            $userId = auth()->id() ?? auth('api')->id();
            $ticketData['support_user_id'] = $userId;

            // Set synced_at to now if not provided
            if (!isset($ticketData['synced_at'])) {
                $ticketData['synced_at'] = now();
            }

            // Parse and format dates to ensure correct timezone
            if (isset($ticketData['call_time'])) {
                $ticketData['call_time'] = \Carbon\Carbon::parse($ticketData['call_time'])->format('Y-m-d H:i:s');
            }
            if (isset($ticketData['synced_at'])) {
                $ticketData['synced_at'] = \Carbon\Carbon::parse($ticketData['synced_at'])->format('Y-m-d H:i:s');
            }

            Log::info('Creating support ticket', [
                'user_id' => $userId,
                'call_time_received' => $request->call_time,
                'call_time_formatted' => $ticketData['call_time'] ?? null,
            ]);

            $ticket = SupportTicket::create($ticketData);

            // Handle attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $this->storeAttachment($ticket, $file);
                }
            }

            // Load relationships
            $ticket->load(['supportUser', 'attachments']);

            return response()->json([
                'success' => true,
                'message' => 'Ticket created successfully',
                'data' => $ticket,
                'already_synced' => false
            ], 201);

        } catch (\Exception $e) {
            Log::error('SupportTicket store error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->except('attachments')
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error creating ticket',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified ticket
     */
    public function show($id)
    {
        try {
            $ticket = SupportTicket::with(['supportUser', 'attachments'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $ticket
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ticket not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified ticket
     */
    public function update(Request $request, $id)
    {
        try {
            $ticket = SupportTicket::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'call_type' => 'sometimes|in:incoming,outgoing,missed',
                'phone_number' => 'sometimes|string|max:255',
                'support_user_id' => 'nullable|uuid|exists:users,id',
                'call_time' => 'sometimes|date',
                'call_duration' => 'nullable|integer|min:0',
                'synced_at' => 'nullable|date',
                'fonction_appelant' => 'nullable|string|max:255',
                'cooperative' => 'nullable|string|max:255',
                'matricule' => 'nullable|string|max:255',
                'delegation_regionale' => 'nullable|string|max:255',
                'localite' => 'nullable|string|max:255',
                'domaine_resolution' => 'nullable|string|max:255',
                'canal_contact' => 'nullable|string|max:255',
                'motif_appel' => 'nullable|string',
                'notes' => 'nullable|string',
                'status' => 'sometimes|in:pending,done',
                'attachments' => 'nullable|array',
                'attachments.*' => 'file|mimes:jpeg,png,jpg,gif,pdf,doc,docx|max:10240',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Update ticket
            $ticket->update($request->except('attachments'));

            // Handle new attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $this->storeAttachment($ticket, $file);
                }
            }

            // Load relationships
            $ticket->load(['supportUser', 'attachments']);

            return response()->json([
                'success' => true,
                'message' => 'Ticket updated successfully',
                'data' => $ticket
            ], 200);

        } catch (\Exception $e) {
            Log::error('SupportTicket update error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'ticket_id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error updating ticket',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified ticket
     */
    public function destroy($id)
    {
        try {
            $ticket = SupportTicket::findOrFail($id);
            $ticket->delete();

            return response()->json([
                'success' => true,
                'message' => 'Ticket deleted successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting ticket',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update ticket status
     */
    public function updateStatus(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'status' => 'required|in:pending,done'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $ticket = SupportTicket::findOrFail($id);
            $ticket->status = $request->status;
            $ticket->save();

            return response()->json([
                'success' => true,
                'message' => 'Ticket status updated successfully',
                'data' => $ticket
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating ticket status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete attachment
     */
    public function deleteAttachment($ticketId, $attachmentId)
    {
        try {
            $attachment = TicketAttachment::where('ticket_id', $ticketId)
                ->where('id', $attachmentId)
                ->firstOrFail();

            $attachment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Attachment deleted successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting attachment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get ticket statistics
     */
    public function statistics(Request $request)
    {
        try {
            $query = SupportTicket::query();

            // Filter by date range if provided
            if ($request->has('start_date')) {
                $query->whereDate('call_time', '>=', $request->start_date);
            }
            if ($request->has('end_date')) {
                $query->whereDate('call_time', '<=', $request->end_date);
            }

            $stats = [
                'total' => (clone $query)->count(),
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'done' => (clone $query)->where('status', 'done')->count(),
                'by_call_type' => [
                    'incoming' => (clone $query)->where('call_type', 'incoming')->count(),
                    'outgoing' => (clone $query)->where('call_type', 'outgoing')->count(),
                    'missed' => (clone $query)->where('call_type', 'missed')->count(),
                ],
                'average_duration' => (clone $query)->avg('call_duration'),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store attachment for a ticket
     */
    protected function storeAttachment($ticket, $file)
    {
        $fileName = time() . '_' . $file->getClientOriginalName();
        $filePath = $file->storeAs('support-tickets/' . $ticket->id, $fileName, 'public');

        TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
        ]);
    }
}
