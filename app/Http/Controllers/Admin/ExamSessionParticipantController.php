<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSessionParticipant;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExamSessionParticipantController extends Controller
{
    use ResponseTrait;

    public function store(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin hanya memiliki izin melihat data dan tidak dapat menambahkan peserta.', 403);
        }

        $validator = Validator::make($request->all(), [
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'user_ids' => 'required|array',
            'user_ids.*' => 'exists:users,id'
        ]);

        if ($validator->fails()) return $this->validationResponse($validator->errors());

        $users = \App\Models\User::whereIn('id', $request->user_ids)->get();
        $createdCount = 0;

        foreach ($users as $user) {
            // Check if already registered for this session
            $exists = ExamSessionParticipant::where('exam_session_id', $request->exam_session_id)
                ->where('user_id', $user->id)
                ->exists();
            
            if (!$exists) {
                ExamSessionParticipant::create([
                    'exam_session_id' => $request->exam_session_id,
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'whatsapp' => $user->phone ?? '-',
                    'address' => $user->address,
                    'access_code' => $this->generateUniqueCode()
                ]);
                $createdCount++;
            }
        }

        if ($createdCount > 0) {
            \Illuminate\Support\Facades\Cache::forget("admin_session_detail_{$request->exam_session_id}");
        }

        return $this->successResponse(null, "$createdCount peserta berhasil ditambahkan", 201);
    }

    public function storeNewUser(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak diizinkan membuat akun atau menambahkan peserta baru.', 403);
        }

        $validator = Validator::make($request->all(), [
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'whatsapp' => 'nullable|string|max:20',
            'address' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $user = \App\Models\User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password),
            'role' => 'basic',
            'phone' => $request->whatsapp,
            'address' => $request->address
        ]);

        $participant = ExamSessionParticipant::create([
            'exam_session_id' => $request->exam_session_id,
            'user_id' => $user->id,
            'name' => $user->name,
            'whatsapp' => $request->whatsapp ?? '-',
            'address' => $request->address,
            'access_code' => $this->generateUniqueCode()
        ]);

        \Illuminate\Support\Facades\Cache::forget("admin_session_detail_{$request->exam_session_id}");

        return $this->successResponse($participant->load('user'), 'Akun peserta baru berhasil dibuat dan ditambahkan ke sesi', 201);
    }

    public function destroy($id)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin menghapus peserta.', 403);
        }

        $participant = ExamSessionParticipant::find($id);
        if (!$participant) return $this->errorResponse('Peserta tidak ditemukan', 404);
        
        $sessionId = $participant->exam_session_id;
        $participant->delete();
        \Illuminate\Support\Facades\Cache::forget("admin_session_detail_{$sessionId}");
        return $this->successResponse(null, 'Peserta berhasil dihapus');
    }

    public function bulkDestroy(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin menghapus peserta.', 403);
        }

        $sessionId = $request->input('exam_session_id');
        $rawParticipantIds = $request->input('participant_ids');
        $normalizedIds = is_array($rawParticipantIds)
            ? array_values(array_unique(array_filter(
                $rawParticipantIds,
                fn ($id) => is_numeric($id) && (int) $id > 0
            )))
            : $rawParticipantIds;

        $payload = [
            'exam_session_id' => $sessionId,
            'participant_ids' => is_array($normalizedIds)
                ? array_map('intval', $normalizedIds)
                : $normalizedIds,
        ];

        $validator = Validator::make($payload, [
            'exam_session_id' => ['required', 'integer', 'exists:exam_sessions,id'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => [
                'integer',
                Rule::exists('exam_session_participants', 'id')
                    ->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId)),
            ],
        ], [
            'exam_session_id.required' => 'Sesi ujian wajib ditentukan.',
            'exam_session_id.exists' => 'Sesi ujian tidak ditemukan.',
            'participant_ids.required' => 'Pilih minimal 1 peserta yang akan dihapus.',
            'participant_ids.min' => 'Pilih minimal 1 peserta yang akan dihapus.',
            'participant_ids.*.exists' => 'Terdapat peserta yang tidak terdaftar pada sesi ujian ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $validatedSessionId = (int) $payload['exam_session_id'];
        $participantIds = $payload['participant_ids'];

        $deletedCount = DB::transaction(function () use ($validatedSessionId, $participantIds): int {
            return ExamSessionParticipant::where('exam_session_id', $validatedSessionId)
                ->whereIn('id', $participantIds)
                ->delete();
        });

        if ($deletedCount > 0) {
            Cache::forget("admin_session_detail_{$validatedSessionId}");
        }

        return $this->successResponse([
            'deleted_count' => $deletedCount,
        ], "{$deletedCount} peserta berhasil dihapus dari sesi");
    }

    public function updatePrivilege(Request $request, $id)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin mengubah privilege peserta.', 403);
        }

        $validator = Validator::make($request->all(), [
            'privilege' => 'required|in:general,premium'
        ]);

        if ($validator->fails()) return $this->validationResponse($validator->errors());

        $participant = ExamSessionParticipant::find($id);
        if (!$participant) return $this->errorResponse('Peserta tidak ditemukan', 404);

        $participant->update([
            'privilege' => $request->privilege
        ]);

        return $this->successResponse($participant, 'Privilege peserta berhasil diubah menjadi ' . ucfirst($request->privilege));
    }

    public function bulkUpdatePrivilege(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin mengubah privilege peserta.', 403);
        }

        $sessionId = $request->input('exam_session_id');
        $rawParticipantIds = $request->input('participant_ids');
        $normalizedIds = is_array($rawParticipantIds)
            ? array_values(array_unique(array_filter(
                $rawParticipantIds,
                fn ($id) => is_numeric($id) && (int) $id > 0
            )))
            : $rawParticipantIds;

        $payload = [
            'exam_session_id' => $sessionId,
            'privilege' => $request->input('privilege'),
            'participant_ids' => is_array($normalizedIds)
                ? array_map('intval', $normalizedIds)
                : $normalizedIds,
        ];

        $validator = Validator::make($payload, [
            'exam_session_id' => ['required', 'integer', 'exists:exam_sessions,id'],
            'privilege' => ['required', 'string', 'in:general,premium'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => [
                'integer',
                Rule::exists('exam_session_participants', 'id')
                    ->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId)),
            ],
        ], [
            'exam_session_id.required' => 'Sesi ujian wajib ditentukan.',
            'exam_session_id.exists' => 'Sesi ujian tidak ditemukan.',
            'privilege.required' => 'Target privilege wajib dipilih.',
            'privilege.in' => 'Privilege harus bernilai general atau premium.',
            'participant_ids.required' => 'Pilih minimal 1 peserta yang akan diubah privilege-nya.',
            'participant_ids.min' => 'Pilih minimal 1 peserta yang akan diubah privilege-nya.',
            'participant_ids.*.exists' => 'Terdapat peserta yang tidak terdaftar pada sesi ujian ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $validatedSessionId = (int) $payload['exam_session_id'];
        $privilege = (string) $payload['privilege'];
        $participantIds = $payload['participant_ids'];

        $updatedCount = DB::transaction(function () use ($validatedSessionId, $participantIds, $privilege): int {
            $query = ExamSessionParticipant::where('exam_session_id', $validatedSessionId)
                ->whereIn('id', $participantIds);

            $matchedCount = (clone $query)->count();

            if ($matchedCount > 0) {
                $query->update([
                    'privilege' => $privilege,
                    'updated_at' => now(),
                ]);
            }

            return $matchedCount;
        });

        if ($updatedCount > 0) {
            Cache::forget("admin_session_detail_{$validatedSessionId}");
        }

        $privilegeLabel = ucfirst($privilege);

        return $this->successResponse([
            'updated_count' => $updatedCount,
            'privilege' => $privilege,
        ], "Privilege {$updatedCount} peserta berhasil diubah menjadi {$privilegeLabel}");
    }

    private function generateUniqueCode()
    {
        do {
            $code = strtoupper(Str::random(6));
        } while (ExamSessionParticipant::where('access_code', $code)->exists());

        return $code;
    }
}
