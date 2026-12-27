<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DeletionRequest;
use App\Models\EmailLog;
use App\Services\PayloadCryptoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AccountController extends Controller
{
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'state' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $user->fill($data);
        $user->save();

        return response()->json(['user' => $user->toApiArray()]);
    }

    public function updatePassword(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        $user = $request->user();
        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:8', 'max:120'],
        ])->validate();

        if (! Hash::check($data['currentPassword'], $user->password)) {
            return response()->json(['error' => 'Current password is incorrect.'], 422);
        }

        $user->password = Hash::make($data['newPassword']);
        $user->save();

        return response()->json(['ok' => true, 'message' => 'Password updated.']);
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $req = DeletionRequest::create([
            'external_id' => 'del-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'reason' => trim($data['reason'] ?? '') ?: 'No longer needed',
            'status' => 'pending',
            'requested_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);

        EmailLog::create([
            'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'to' => $user->email,
            'subject' => 'Account deletion request received — Vishu eStore',
            'category' => 'Account Deletion',
            'body_preview' => 'Your deletion request has been logged for review.',
            'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);

        ActivityLog::record('Privacy', "Account deletion requested by {$user->email}");

        return response()->json(['deletionRequest' => $req->toApiArray()], 201);
    }
}
