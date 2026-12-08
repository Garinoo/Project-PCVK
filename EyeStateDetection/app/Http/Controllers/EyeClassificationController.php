<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class EyeClassificationController extends Controller
{
    public function index()
    {
        return view('eye-classifier');
    }

    public function predict(Request $request)
    {
        $request->validate([
            'eye_image' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $file = $request->file('eye_image');$apiUrl = config('services.python_eye.api_url', 'http://127.0.0.1:8001/api/predict/');

        try {
            $response = Http::timeout(15)
                ->attach(
                    'image',
                    fopen($file->getRealPath(), 'r'),$file->getClientOriginalName()
                )
                ->post($apiUrl);

            if ($response->failed()) {
                $msg =$response->json('message')
                    ?? $response->json('error')
                    ?? 'Server Python gagal memproses gambar.';

                if ($request->wantsJson()) {
                    return response()->json(['error' => $msg], 502);
                }

                return back()->withInput()->with('error', $msg);
            }

            $result =$response->json();

            if ($request->wantsJson()) {
                return response()->json($result);
            }

            $imageBase64 = base64_encode(file_get_contents($file->getRealPath()));
            $mimeType =$file->getMimeType();

            return view('eye-classifier', [
                'result' => $result,
                'previewSrc' => "data:{$mimeType};base64,{$imageBase64}",
            ]);
        } catch (ConnectionException) {
            $msg = 'Server Python belum menyala di ' .$apiUrl;

            if ($request->wantsJson()) {
                return response()->json(['error' => $msg], 503);
            }

            return back()->withInput()->with('error', $msg);
        }
    }
}