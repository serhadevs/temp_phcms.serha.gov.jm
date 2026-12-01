<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EstablishmentClinics;
use App\Models\PermitApplication;
use App\Models\SignOff;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use ZipArchive;
use setasign\Fpdi\Fpdi;
use App\Jobs\GeneratePermitsZip;
use App\Models\PermitDownload;


class PermitApplicationApi extends Controller
{

    public function index()
    {
        Log::channel('systemOperations')->info('Fetching permit application list');
        return view('verify.index');
    }

    public function dataPage()
    {
        return view('verify.data-protection');
    }
    public function termsPage()
    {
        return view('verify.terms');
    }

    public function fetchApplications($permit_no)
    {
        Log::channel('systemOperations')->info('Fetching permit application', ['permit_no' => $permit_no]);
        try {
            $applicant = PermitApplication::with(
                'permitCategory:id,name',
                'payment',
                'establishmentClinics',
                'signOffs',
                'testResults',
                'healthInterviews.healthInterviewSymptom.symptoms',
                'appointment',
                'messages'
            )
                ->where('permit_no', $permit_no)->first();

            if (!$applicant) {
                return response()->json(
                    ['message' => 'No applications found.'],
                    404
                );
            }

            //$token = $applicant->createToken('PHCMS')->plainTextToken;

            return response()->json([
                "status" => "success",
                "applicant" => $applicant,
                // "token" => $token,
            ], 200);
        } catch (\Exception $e) {
            Log::channel('systemOperations')->error('Failed to fetch permit application: ' . $e->getMessage(), ['permit_no' => $permit_no]);
            return response()->json(['message' => 'An error occurred while fetching applications.', 'error' => $e->getMessage()], 500);
        }
    }



    public function verifyPermit(Request $request, $permit_no)
    {
        $permitNo = strtoupper(trim($permit_no));

        $applicant = PermitApplication::with('signOffs')
            ->whereRaw('UPPER(permit_no) = ?', [$permitNo])
            ->first();

        if (!$applicant) {
            return response()->json([
                'success' => false,
                'message' => 'No application found.',
                'applicant' => null,
                'token' => null,
                'url' => null,
            ], 404);
        }

        // Require either a valid signed QR URL or secondary identity verification (lastname + DOB)
        if (!$request->hasValidSignature()) {
            $lastname = strtolower(trim((string) $request->query('lastname', '')));
            $dob = trim((string) $request->query('date_of_birth', ''));
            $applicantDob = $applicant->date_of_birth
                ? Carbon::parse($applicant->date_of_birth)->toDateString()
                : null;

            $secondaryVerified = $lastname !== ''
                && $dob !== ''
                && hash_equals(strtolower(trim((string) $applicant->lastname)), $lastname)
                && $applicantDob !== null
                && hash_equals($applicantDob, $dob);

            if (!$secondaryVerified) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Secondary verification or a valid signed link is required.',
                    ], 403);
                }

                return redirect('/verify-permit/home')
                    ->withErrors(['verification' => 'Please verify your details to view this permit.']);
            }
        }

        DB::table('retrieval_attempts')->insert([
            'firstname' => strtolower(trim($applicant->firstname)) ?: null,
            'lastname' => strtolower(trim($applicant->lastname)) ?: null,
            'date_of_birth' => $applicant->date_of_birth,
            'permit_no' => $permitNo,
            'ip_address' => request()->ip(),
            'user_agent' => substr(request()->userAgent(), 0, 255),
            'success' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $state = $this->resolvePermitStateUnified($applicant);

        // if ($state['signOff']) {
        //     $state['signOff']->trackAccess(
        //         'viewed',
        //         'api',
        //         request()
        //     );
        // }


        $isExpired = false;
        $signOff = null;
        $expiry = null;

        // Handle both single model and collection using Laravel helpers
        if ($applicant->signOffs) {
            // Check if it's a collection using instanceof
            if ($applicant->signOffs instanceof \Illuminate\Database\Eloquent\Collection) {
                $signOff = $applicant->signOffs->first();
            } else {
                // It's a single model
                $signOff = $applicant->signOffs;
            }
        }

        // Only mark as expired if we have a sign-off AND it's actually granted AND has expiry date
        if ($signOff && $signOff->is_granted && $signOff->expiry_date) {
            $expiry = \Carbon\Carbon::parse($signOff->expiry_date);
            $isExpired = $expiry->isPast();
        }


        Log::info('Permit expiry check', [
            'permit_no' => $permitNo,
            'has_signoff' => $signOff ? true : false,
            'is_granted' => $signOff?->is_granted ?? false,
            'expiry_date' => $signOff?->expiry_date ?? null,
            'is_expired' => $isExpired,
            'today' => now()->toDateString(),
        ]);

        $token = bin2hex(random_bytes(32));

        DB::table('verification_tokens')->insert([
            'permit_application_id' => $applicant->id,
            'token_hash' => hash('sha256', $token),
            'ip_address' => request()->ip(),
            'user_agent' => substr(request()->userAgent(), 0, 255),
            'expires_at' => now()->addMinutes(5),
            'used' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        session([
            'verified_permit_id' => $applicant->id,
            'verified_permit_hash' => hash_hmac(
                'sha256',
                $applicant->permit_no . $applicant->date_of_birth,
                config('app.key')
            ),
            'permit_status' => $state['permitStatus'],
            'permit_is_expired' => $isExpired,
        ]);

        $url = URL::temporarySignedRoute(
            'verify.certificate',
            now()->addMinutes(5),
            ['token' => $token]
        );

        return redirect($url);
    }

    public function retrievePermit(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'firstname'          => 'required|string',
            'lastname'           => 'required|string',
            'date_of_birth'      => 'required|date',
            'permit_no'          => 'nullable|string|required_without:application_number',
            'application_number' => 'nullable|string|required_without:permit_no',
        ], [
            'permit_no.required_without' =>
            'Permit Number is required(if you do not have your Application Number).',
            'application_number.required_without' =>
            'Application Number is required(if you do not have your Permit Number).',
        ]);

        $validated = $validated->validate();

        $firstname = strtolower(trim($validated['firstname']));
        $lastname  = strtolower(trim($validated['lastname']));
        $dob       = $validated['date_of_birth'];
        $permitNo  = strtoupper(trim($validated['permit_no']));
        $applicationNumber = strtoupper(trim($validated['application_number']));

        // dd($request->all());

        // $applicant = PermitApplication::whereRaw('LOWER(firstname) = ?', [$firstname])
        //     ->whereRaw('LOWER(lastname) = ?', [$lastname])
        //     ->whereDate('date_of_birth', $dob)
        //     ->whereRaw('UPPER(permit_no) = ?', [$permitNo])
        //     ->first();

        $query = PermitApplication::whereRaw('LOWER(firstname) = ?', [$firstname])
            ->whereRaw('LOWER(lastname) = ?', [$lastname])
            ->whereDate('date_of_birth', $dob);

        // if (!empty($permitNo)) {
        //     $query->whereRaw('UPPER(permit_no) = ?', [strtoupper($permitNo)]);
        // } else {
        //     $query->where('id', $applicationNumber);
        // }else{
        //     $query->where('establishment_clinic_id',$applicationNumber);
        // }

        if (!empty($permitNo)) {
            $query->whereRaw('UPPER(permit_no) = ?', [strtoupper($permitNo)]);
        } else {
            $query->where(function ($q) use ($applicationNumber) {
                $q->where('id', $applicationNumber)
                    ->orWhere('establishment_clinic_id', $applicationNumber);
            });
        }

        $applicant = $query->first();

        if (!$applicant) {
            return back()->withErrors([
                'not_found' => 'No application found. Please check your details.'
            ]);
        }

        DB::table('retrieval_attempts')->insert([
            'firstname' => $firstname,
            'lastname' => $lastname,
            'date_of_birth' => $dob,
            'permit_no' => $permitNo,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'success' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $state = $this->resolvePermitStateUnified($applicant);

        // if ($state['signOff']) {
        //     $state['signOff']->trackAccess(
        //         'viewed',
        //         'web_portal_form',
        //         $request
        //     );
        // }

        $token = bin2hex(random_bytes(32));

        DB::table('verification_tokens')->insert([
            'permit_application_id' => $applicant->id,
            'token_hash'            => hash('sha256', $token),
            'ip_address'            => $request->ip(),
            'user_agent'            => $request->userAgent(),
            'expires_at'            => now()->addMinutes(5),
            'used'                  => false,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        $url = URL::temporarySignedRoute(
            'verify.certificate',
            now()->addMinutes(5),
            ['token' => $token]
        );


        session([
            'verified_permit_id' => $applicant->id,
            'verified_permit_hash' => hash_hmac(
                'sha256',
                $applicant->permit_no . $applicant->date_of_birth,
                config('app.key')
            ),
            'permit_status' => $state['permitStatus'],
            'permit_is_expired' => $state['isExpired'],
        ]);

        return redirect($url);
    }




    public function showCertificate(Request $request, $token)
    {
        Log::channel('systemOperations')->info('Viewing permit verification certificate');
        $tokenHash = hash('sha256', $token);

        $record = DB::table('verification_tokens')
            ->where('token_hash', $tokenHash)
            ->first();

        if (!$record) {
            abort(403, 'Invalid verification link.');
        }

        if (now()->gt(Carbon::parse($record->expires_at))) {
            abort(403, 'Verification link expired.');
        }

        DB::table('verification_tokens')
            ->where('token_hash', $tokenHash)
            ->update(['used' => true, 'used_at' => now()]);

        // $applicant = PermitApplication::with(
        //     'permitCategory',
        //     'payment',
        //     'establishmentClinics',
        //     'signOffs',
        //     'testResults',
        //     'healthInterviews.healthInterviewSymptom.symptoms',
        //     'appointment.editTransactions',
        //     'messages'
        // )->findOrFail($record->permit_application_id);

        $applicant = PermitApplication::with(
            'permitCategory',
            'payment',
            'establishmentClinics',
            'signOffs',
            'testResults',
            'healthInterviews.healthInterviewSymptom.symptoms',
            'appointment.editTransactions',
            'messages'
        )
            ->where('id', $record->permit_application_id)
            ->orWhere('establishment_clinic_id', $record->permit_application_id)
            ->firstOrFail();

            //dd($applicant->permitCategory);
        // 🔥 ROBUST EXPIRY CALCULATION
        $isExpired = false;
        $signOff = null;
        $expiry = null;

        // Handle both single model and collection using Laravel helpers
        if ($applicant->signOffs) {
            // Check if it's a collection using instanceof
            if ($applicant->signOffs instanceof \Illuminate\Database\Eloquent\Collection) {
                $signOff = $applicant->signOffs->first();
            } else {
                // It's a single model
                $signOff = $applicant->signOffs;
            }
        }

        // Only mark as expired if we have a sign-off AND it's actually granted AND has expiry date
        if ($signOff && $signOff->is_granted && $signOff->expiry_date) {
            $expiry = \Carbon\Carbon::parse($signOff->expiry_date);
            $isExpired = $expiry->isPast();
        }

        // Debug log (remove after testing)
        Log::info('Certificate display expiry check', [
            'permit_no' => $applicant->permit_no,
            'has_signoff' => $signOff ? true : false,
            'is_granted' => $signOff?->is_granted ?? false,
            'expiry_date' => $signOff?->expiry_date ?? null,
            'is_expired' => $isExpired,
            'today' => now()->toDateString(),
        ]);

        return response()
            ->view('verify.certificate', compact('applicant', 'signOff', 'expiry', 'isExpired', 'token'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 1990 00:00:00 GMT');
    }


    public function downloadCertificate(Request $request, $id)
    {
        $applicant = PermitApplication::with([
            'permitCategory',
            'signOffs',
            'testResults'
        ])->findOrFail($id);

        // When accessed via authenticated mobile API, ensure OnlineUser owns this permit
        $user = $request->user();
        if ($user instanceof \App\Models\OnlineUser) {
            $ownsByPermit = !empty($user->permit_no)
                && strcasecmp((string) $user->permit_no, (string) $applicant->permit_no) === 0;
            $ownsByEmail = !empty($user->email)
                && !empty($applicant->email)
                && strcasecmp((string) $user->email, (string) $applicant->email) === 0;

            if (!$ownsByPermit && !$ownsByEmail) {
                abort(403, 'You are not authorized to download this permit.');
            }
        }

        // Check if expired
        if ($applicant->signOffs && now()->gt($applicant->signOffs->expiry_date)) {
            Log::warning('Expired permit download attempted', [
                'permit_id' => $id,
                'ip' => $request->ip(),
            ]);
            abort(403, 'Expired permits cannot be downloaded.');
        }

        $signOff = $applicant->signOffs;

        // Track download
        if ($signOff) {
            $signOff->trackAccess(
                'downloaded',
                'web_portal_download',
                $request
            );
        }

        // Generate signed QR code URL
        $qrUrl = URL::signedRoute('permit.verify', ['permit_no' => $applicant->permit_no]);
        $qrImage = base64_encode(
            QrCode::format('png')
                ->size(160)
                ->margin(1)
                ->generate($qrUrl)
        );

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('verify.permitCardPdf', [
            'applicant' => $applicant,
            'qrImage' => $qrImage,
        ])->setPaper('A4');

        Log::info('Certificate downloaded', [
            'permit_id' => $applicant->id,
            'permit_no' => $applicant->permit_no,
            'ip' => $request->ip(),
        ]);

        return $pdf->download('Food_Handlers_Permit_' . $applicant->permit_no . '.pdf')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function generateLink(Request $request, $permitNo)
    {
        Log::channel('systemOperations')->info('Generating permit verification link', ['permit_no' => $permitNo]);
        $applicant = PermitApplication::with(
            'permitCategory',
            'payment',
            'establishmentClinics',
            'signOffs',
            'testResults',
            'healthInterviews.healthInterviewSymptom.symptoms',
            'appointment.editTransactions',
            'messages'
        )->where('permit_no', $permitNo)->first();

        if (!$applicant) {
            return response()->json(['message' => 'Permit not found'], 404);
        }

        $user = $request->user();
        if ($user instanceof \App\Models\OnlineUser) {
            $ownsByPermit = !empty($user->permit_no)
                && strcasecmp((string) $user->permit_no, (string) $applicant->permit_no) === 0;
            $ownsByEmail = !empty($user->email)
                && !empty($applicant->email)
                && strcasecmp((string) $user->email, (string) $applicant->email) === 0;

            if (!$ownsByPermit && !$ownsByEmail) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        }

        $token = bin2hex(random_bytes(32));

        DB::table('verification_tokens')->insert([
            'permit_application_id' => $applicant->id,
            'token_hash'   => hash('sha256', $token),
            'ip_address'   => $request->ip(),
            'user_agent'   => substr((string) $request->userAgent(), 0, 255),
            'expires_at'   => now()->addMinutes(5),
            'used'         => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
        $url = URL::temporarySignedRoute(
            'verify.certificate',
            now()->addMinutes(5),
            ['token' => $token]
        );

        return response()->json([
            'verify_url' => $url
        ]);
    }

    public function qrVerify(Request $request)
    {
        Log::channel('systemOperations')->info('Verifying permit via QR scan');
        // Validate query string from QR
        $data = $request->validate([
            'firstname'     => 'required|string',
            'lastname'      => 'required|string',
            'date_of_birth' => 'required|date',
            'permit_no'     => 'required|string',
        ]);

        // Call your existing POST API internally
        $response = Http::post(url('/api/verify-permit/retrieve'), $data);

        if (!$response->successful()) {
            abort(404, 'Permit not found');
        }

        $token = $response->json()['token'];

        return redirect("/verify-permit/certificate/$token");
    }

    private function processPermitVerification($applicant, Request $request, string $source)
    {
        $signOff = $applicant->signOffs;

        // expiry (ONLY ONE SOURCE OF TRUTH)
        $expiry = optional($signOff)->expiry_date;

        $isExpired = $expiry
            ? now()->gt(Carbon::parse($expiry))
            : false;

        $permitStatus = $signOff
            ? ($isExpired ? 'expired' : 'valid')
            : 'not_signed_off';

        // optional tracking (never blocks flow)
        if ($signOff) {
            $signOff->trackAccess('viewed', $source, $request);
        }

        // ALWAYS generate token
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        DB::table('verification_tokens')->insert([
            'permit_application_id' => $applicant->id,
            'token_hash'            => $tokenHash,
            'ip_address'            => $request->ip(),
            'user_agent'            => $request->userAgent(),
            'expires_at'            => now()->addMinutes(5),
            'used'                  => false,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        $url = URL::temporarySignedRoute(
            'verify.certificate',
            now()->addMinutes(5),
            ['token' => $token]
        );

        session([
            'verified_permit_id' => $applicant->id,
            'verified_permit_hash' => hash_hmac(
                'sha256',
                $applicant->permit_no . $applicant->date_of_birth,
                config('app.key')
            ),
            'permit_status' => $permitStatus,
            'permit_is_expired' => $isExpired,
        ]);

        Log::info('Permit verified', [
            'permit_id' => $applicant->id,
            'permit_no' => $applicant->permit_no,
            'source' => $source,
            'ip' => $request->ip(),
        ]);

        return redirect($url);
    }



    private function resolvePermitStateUnified($applicant)
    {
        $signOff = $applicant->signOffs?->first();

        $expiry = $signOff?->expiry_date;

        $isExpired = false;

        if ($expiry) {
            $isExpired = \Carbon\Carbon::parse($expiry)->isPast();
        }

        return [
            'signOff' => $signOff,
            'permitStatus' => $signOff?->is_granted ? 'APPROVED' : 'PENDING',
            'isExpired' => $isExpired,
        ];
    }

    public function onsite()
    {
        return view('verify.verify_onsite');
    }

    public function onsiteRetrievel(Request $request)
    {
        $validated = $request->validate([
            'company_name' => 'nullable|string|max:255',
            'application_number' => 'nullable|string|max:50',
            // 'email_address' => 'nullable|email|max:255',
        ]);

        // Require at least one search field to avoid unbounded/empty queries
        if (empty(array_filter($validated))) {
            return back()->with('error', 'Please provide the name of your company and the application number.');
        }

        $onsite = EstablishmentClinics::with('permits', 'signOff')
            ->when(
                $validated['application_number'] ?? null,
                fn($query, $value) => $query->where('id', $value)
            )
            ->when(
                $validated['company_name'] ?? null,
                fn($query, $value) => $query->where('name', 'like', "%{$value}%")
            )
            // ->when(
            //     $validated['email_address'] ?? null,
            //     fn($query, $value) => $query->where('email_address', $value)
            // )
            // ->where('sign_off_status', 1) // uncomment if this filter should always apply
            ->first();

        if (!$onsite) {
            return back()->with('error', 'We did not find a record matching that application number');
        }


        // Signed URL, valid for 120 minutes, scoped to this specific establishment
        $signedUrl = URL::temporarySignedRoute(
            'verify.onsite.show',
            now()->addMinutes(120),
            ['onsite' => $onsite->id]
        );

        return redirect()->to($signedUrl);
    }

    public function onsiteShow(int $onsite)
    {
        try {
            $onsite = EstablishmentClinics::with(['permits.signOffs'])
                ->findOrFail($onsite);



            $signedOffCount = $onsite->permits->where('sign_off_status', 1)->count();
            $expiryDates = $onsite->permits
                ->pluck('signOffs.expiry_date')
                ->filter()
                ->map(fn($date) => \Carbon\Carbon::parse($date))
                ->sort();

            $earliestExpiry = $expiryDates->first();
            $latestExpiry = $expiryDates->last();

            return view('verify.verify_onsite_show', compact('onsite', 'signedOffCount', 'earliestExpiry', 'latestExpiry'));
        } catch (ModelNotFoundException $e) {
            Log::error('Onsite verification record not found: ' . $e->getMessage(), [
                'establishment_id' => $onsite,
            ]);

            return redirect()
                ->back()
                ->with('error', 'The requested onsite verification record was not found.');
        } catch (\Exception $e) {
            Log::error('Error loading onsite verification: ' . $e->getMessage(), [
                'establishment_id' => $onsite,
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'An error occurred while loading this record. Please try again.');
        }
    }

    // public function downloadPermits(Request $request, int $onsite)
    // {
    //     set_time_limit(120);
    //     try {
    //         $applicants = PermitApplication::with([
    //             'permitCategory',
    //             'signOffs',
    //             'testResults'
    //         ])->where('establishment_clinic_id', $onsite)->where('sign_off_status', 1)->get();

    //         //dd($applicants->sign_off_status);

    //         if ($applicants->isEmpty()) {
    //             return $this->failResponse($request, 'No permits found for this establishment.');
    //         }

    //         $applicantsData = [];

    //         foreach ($applicants as $applicant) {
    //             try {
    //                 $qrUrl = url('/api/verify-permit/' . $applicant->permit_no);

    //                 $qrImage = base64_encode(
    //                     QrCode::format('png')
    //                         ->size(160)
    //                         ->margin(1)
    //                         ->generate($qrUrl)
    //                 );

    //                 $applicantsData[] = [
    //                     'applicant' => $applicant,
    //                     'qrImage' => $qrImage,
    //                 ];
    //             } catch (\Throwable $innerException) {
    //                 Log::error('Failed to generate QR code for permit', [
    //                     'permit_no' => $applicant->permit_no ?? null,
    //                     'establishment_clinic_id' => $onsite,
    //                     'error' => $innerException->getMessage(),
    //                 ]);
    //                 continue;
    //             }
    //         }

    //         if (empty($applicantsData)) {
    //             return $this->failResponse($request, 'Unable to generate any permits for this establishment.');
    //         }

    //         $pdf = Pdf::loadView('verify.onsiteCardPdf', [
    //             'applicants' => $applicantsData,
    //         ])->setPaper('A4');

    //         $fileName = 'Food_Handlers_Permits_' . $onsite . '_' . now()->timestamp . '.pdf';

    //         return $pdf->download($fileName)
    //             ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    //     } catch (\Throwable $e) {
    //         Log::error('Failed to download permits', [
    //             'establishment_clinic_id' => $onsite,
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //         ]);

    //         return $this->failResponse($request, 'Something went wrong while generating the permits. Please try again.');
    //     }
    // }

    // public function downloadPermits(Request $request, int $onsite)
    // {
    //     set_time_limit(120);

    //     try {
    //         $applicants = PermitApplication::with([
    //             'permitCategory',
    //             'signOffs',
    //             'testResults'
    //         ])->where('establishment_clinic_id', $onsite)->where('sign_off_status', 1)->get();

    //         if ($applicants->isEmpty()) {
    //             return $this->failResponse($request, 'No permits found for this establishment.');
    //         }

    //         $applicantsData = [];

    //         foreach ($applicants as $applicant) {
    //             try {
    //                 $qrImage = $this->generateQrImage($applicant);

    //                 $applicantsData[] = [
    //                     'applicant' => $applicant,
    //                     'qrImage' => $qrImage,
    //                 ];
    //             } catch (\Throwable $innerException) {
    //                 Log::error('Failed to generate QR code for permit', [
    //                     'permit_no' => $applicant->permit_no ?? null,
    //                     'establishment_clinic_id' => $onsite,
    //                     'error' => $innerException->getMessage(),
    //                 ]);
    //                 continue;
    //             }
    //         }

    //         if (empty($applicantsData)) {
    //             return $this->failResponse($request, 'Unable to generate any permits for this establishment.');
    //         }

    //         $pdf = Pdf::loadView('verify.onsiteCardPdf', [
    //             'applicants' => $applicantsData,
    //         ])->setPaper('A4');

    //         $fileName = 'Food_Handlers_Permits_' . $onsite . '_' . now()->timestamp . '.pdf';

    //         return $pdf->download($fileName)
    //             ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    //     } catch (\Throwable $e) {
    //         Log::error('Failed to download permits', [
    //             'establishment_clinic_id' => $onsite,
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //         ]);

    //         return $this->failResponse($request, 'Something went wrong while generating the permits. Please try again.');
    //     }
    // }

    // public function downloadPermits(Request $request, int $onsite)
    // {
    //     set_time_limit(120);

    //     try {
    //         $applicants = PermitApplication::with([
    //             'permitCategory',
    //             'signOffs',
    //             'testResults'
    //         ])->where('establishment_clinic_id', $onsite)->where('sign_off_status', 1)->get();

    //         if ($applicants->isEmpty()) {
    //             return $this->failResponse($request, 'No permits found for this establishment.');
    //         }

    //         // Ensure a temp directory exists for building the zip
    //         $tempDir = storage_path('app/temp');
    //         if (!file_exists($tempDir)) {
    //             mkdir($tempDir, 0755, true);
    //         }

    //         $zipFileName = 'Food_Handlers_Permits_' . $onsite . '_' . now()->timestamp . '.zip';
    //         $zipPath = $tempDir . '/' . $zipFileName;

    //         $zip = new ZipArchive();

    //         if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    //             throw new \Exception('Could not create ZIP archive.');
    //         }

    //         $addedCount = 0;

    //         foreach ($applicants as $applicant) {
    //             try {
    //                 $qrImage = $this->generateQrImage($applicant);

    //                 $pdf = Pdf::loadView('verify.onsiteCardPdf', [
    //                     'applicants' => [
    //                         ['applicant' => $applicant, 'qrImage' => $qrImage],
    //                     ],
    //                 ])->setPaper('A4');

    //                 $permitFileName = 'Food_Handlers_Permit_' . $applicant->permit_no . '.pdf';

    //                 $zip->addFromString($permitFileName, $pdf->output());
    //                 $addedCount++;
    //             } catch (\Throwable $innerException) {
    //                 Log::error('Failed to generate individual PDF for permit', [
    //                     'permit_no' => $applicant->permit_no ?? null,
    //                     'establishment_clinic_id' => $onsite,
    //                     'error' => $innerException->getMessage(),
    //                 ]);
    //                 continue;
    //             }
    //         }

    //         $zip->close();

    //         if ($addedCount === 0) {
    //             @unlink($zipPath);
    //             return $this->failResponse($request, 'Unable to generate any permits for this establishment.');
    //         }

    //         return response()->download($zipPath, $zipFileName, [
    //             'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
    //         ])->deleteFileAfterSend(true);
    //     } catch (\Throwable $e) {
    //         Log::error('Failed to download permits', [
    //             'establishment_clinic_id' => $onsite,
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //         ]);

    //         return $this->failResponse($request, 'Something went wrong while generating the permits. Please try again.');
    //     }
    // }

    // public function downloadPermits(Request $request, int $onsite)
    // {
    //     set_time_limit(120);

    //     try {
    //         // $applicants = PermitApplication::with([
    //         //     'permitCategory',
    //         //     'signOffs',
    //         //     'testResults'
    //         // ])->where('establishment_clinic_id', $onsite)->where('sign_off_status', 1)->get();

    //         $applicants = PermitApplication::select([
    //             'id',
    //             'establishment_clinic_id',
    //             'permit_no',
    //             'firstname',
    //             'middlename',
    //             'lastname',
    //             'photo_upload',
    //             // 'permit_category_id', // foreign key required for the permitCategory relation to resolve
    //             'sign_off_status',
    //         ])
    //             ->with([
    //                 'permitCategory',
    //                 'signOffs',
    //                 'testResults',
    //             ])
    //             ->where('establishment_clinic_id', $onsite)
    //             ->where('sign_off_status', 1)
    //             ->get();

    //         if ($applicants->isEmpty()) {
    //             return $this->failResponse($request, 'No permits found for this establishment.');
    //         }

    //         $applicantsData = [];

    //         foreach ($applicants as $applicant) {
    //             try {
    //                 $qrImage = $this->generateQrImage($applicant);

    //                 $applicantsData[] = [
    //                     'applicant' => $applicant,
    //                     'qrImage' => $qrImage,
    //                 ];
    //             } catch (\Throwable $innerException) {
    //                 Log::error('Failed to generate QR code for permit', [
    //                     'permit_no' => $applicant->permit_no ?? null,
    //                     'establishment_clinic_id' => $onsite,
    //                     'error' => $innerException->getMessage(),
    //                 ]);
    //                 continue;
    //             }
    //         }

    //         if (empty($applicantsData)) {
    //             return $this->failResponse($request, 'Unable to generate any permits for this establishment.');
    //         }

    //         $tempDir = storage_path('app/temp');
    //         if (!file_exists($tempDir)) {
    //             mkdir($tempDir, 0755, true);
    //         }

    //         // ---- Render ONCE: a single combined multi-page PDF ----
    //         $pdf = Pdf::loadView('verify.onsiteCardPdf', [
    //             'applicants' => $applicantsData,
    //         ])->setPaper('A4');

    //         $combinedPath = $tempDir . '/combined_' . $onsite . '_' . now()->timestamp . '.pdf';
    //         file_put_contents($combinedPath, $pdf->output());

    //         // ---- Split the combined PDF into one file per applicant ----
    //         $zipFileName = 'Food_Handlers_Permits_' . $onsite . '_' . now()->timestamp . '.zip';
    //         $zipPath = $tempDir . '/' . $zipFileName;

    //         $zip = new ZipArchive();
    //         if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    //             @unlink($combinedPath);
    //             throw new \Exception('Could not create ZIP archive.');
    //         }

    //         $sourcePageCount = (new Fpdi())->setSourceFile($combinedPath);

    //         if ($sourcePageCount !== count($applicantsData)) {
    //             Log::warning('Page count does not match applicant count — some certificates may span multiple pages.', [
    //                 'establishment_clinic_id' => $onsite,
    //                 'expected' => count($applicantsData),
    //                 'actual_pages' => $sourcePageCount,
    //             ]);
    //         }

    //         foreach ($applicantsData as $index => $data) {
    //             $pageNumber = $index + 1;
    //             if ($pageNumber > $sourcePageCount) {
    //                 break; // safety guard if page counts ever mismatch
    //             }

    //             $splitPdf = new Fpdi();
    //             $splitPdf->setSourceFile($combinedPath);
    //             $template = $splitPdf->importPage($pageNumber);
    //             $size = $splitPdf->getTemplateSize($template);

    //             $splitPdf->AddPage(
    //                 $size['orientation'],
    //                 [$size['width'], $size['height']]
    //             );
    //             $splitPdf->useTemplate($template);

    //             $permitNo = $data['applicant']->permit_no ?? "permit_{$pageNumber}";
    //             $permitFileName = 'Food_Handlers_Permit_' . $permitNo . '.pdf';

    //             $zip->addFromString($permitFileName, $splitPdf->Output('S'));
    //         }

    //         $zip->close();
    //         @unlink($combinedPath);

    //         return response()->download($zipPath, $zipFileName, [
    //             'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
    //         ])->deleteFileAfterSend(true);
    //     } catch (\Throwable $e) {
    //         Log::error('Failed to download permits', [
    //             'establishment_clinic_id' => $onsite,
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //         ]);

    //         return $this->failResponse($request, 'Something went wrong while generating the permits. Please try again.');
    //     }
    // }

    // Kicks off the job, returns immediately with a signed URL to poll
    public function requestPermitsDownload(Request $request, int $onsite)
    {
        $download = PermitDownload::create([
            'establishment_clinic_id' => $onsite,
            'status' => 'pending',
        ]);

        GeneratePermitsZip::dispatch($onsite, $download->token);

        return response()->json([
            'token' => $download->token,
            'status_url' => URL::temporarySignedRoute(
                'permits.download.status',
                now()->addHours(2),
                ['token' => $download->token]
            ),
        ]);
    }

    // Polled repeatedly by the frontend until status is "ready" or "failed"
    public function permitsDownloadStatus(string $token)
    {
        $download = PermitDownload::where('token', $token)->firstOrFail();

        return response()->json([
            'status' => $download->status,
            'error' => $download->error_message,
            'download_url' => $download->status === 'ready'
                ? URL::temporarySignedRoute(
                    'permits.download.file',
                    now()->addHours(2),
                    ['token' => $download->token]
                )
                : null,
        ]);
    }

    // Serves the finished file once ready
    public function permitsDownloadFile(string $token)
    {
        $download = PermitDownload::where('token', $token)
            ->where('status', 'ready')
            ->firstOrFail();

        if ($download->expires_at && now()->gt($download->expires_at)) {
            abort(403, 'Download link has expired.');
        }

        if (!Storage::exists($download->file_path)) {
            abort(404, 'File no longer available.');
        }

        return Storage::download($download->file_path, $download->file_name);
    }

    /**
     * Return a JSON error for AJAX/fetch requests, or a redirect for normal form submits.
     */
    private function failResponse(Request $request, string $message)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['error' => $message], 422);
        }

        return back()->with('error', $message);
    }

    private function generateQrImage(PermitApplication $applicant): string
    {
        $qrUrl = URL::signedRoute('permit.verify', ['permit_no' => $applicant->permit_no]);

        return base64_encode(
            QrCode::format('png')
                ->size(160)
                ->margin(1)
                ->generate($qrUrl)
        );
    }
}
