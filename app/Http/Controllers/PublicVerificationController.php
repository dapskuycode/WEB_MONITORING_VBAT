<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Membership;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class PublicVerificationController extends Controller
{
    public function verifyCertificate(string $code): Response
    {
        $cert = Certificate::with(['user:id,name', 'course:id,title'])
            ->where('is_public', true)
            ->where(fn ($q) => $q->where('certificate_number', $code)->orWhere('verification_token', $code))
            ->first();

        if (! $cert) {
            return response(
                $this->renderHtml(
                    'Sertifikat Tidak Ditemukan',
                    'Nomor atau kode sertifikat tidak terdaftar di sistem VBAT Ponsel.',
                    false,
                    ['Kode' => $code]
                ),
                404
            );
        }

        $isValid = ($cert->status ?? 'active') !== 'revoked';

        return response(
            $this->renderHtml(
                $isValid ? 'Sertifikat Terverifikasi' : 'Sertifikat Dicabut',
                $isValid
                    ? 'Sertifikat kelulusan ini resmi diterbitkan oleh VBAT Ponsel.'
                    : 'Sertifikat ini telah dicabut dan tidak lagi berlaku.',
                $isValid,
                [
                    'Nomor Sertifikat' => $cert->certificate_number,
                    'Pemegang' => $cert->identity_snapshot['name'] ?? $cert->user?->name ?? '-',
                    'Kelas' => $cert->identity_snapshot['course_title'] ?? $cert->course?->title ?? '-',
                    'Tanggal Terbit' => $cert->issued_at?->translatedFormat('d M Y') ?? '-',
                    ...($isValid ? [] : ['Tanggal Dicabut' => $cert->revoked_at?->translatedFormat('d M Y') ?? '-']),
                ]
            ),
            200
        );
    }

    /** Landing page for shared course links: outline only, never lesson content or media. */
    public function course(int $course): View
    {
        $course = Course::published()->findOrFail($course);

        return view('pages.public-course', [
            'course' => $course,
            'modules' => $course->lessons()->where('status', 'published')->pluck('title'),
        ]);
    }

    public function verifyMembership(string $membershipNumber): Response
    {
        $membership = Membership::with('user:id,name')
            ->where('membership_number', $membershipNumber)
            ->first();

        if (! $membership) {
            return response(
                $this->renderHtml(
                    'KTA Tidak Ditemukan',
                    'Nomor Kartu Tanda Anggota (KTA) tidak terdaftar di sistem VBAT Ponsel.',
                    false,
                    ['Nomor KTA' => $membershipNumber]
                ),
                404
            );
        }

        $isActive = $membership->isActive();
        $name = $membership->user?->name ?? '-';
        $expires = $membership->expires_at ? Carbon::parse($membership->expires_at) : null;

        return response(
            $this->renderHtml(
                $isActive ? 'KTA VBAT Aktif & Terverifikasi' : 'KTA Tidak Aktif',
                $isActive
                    ? 'Anggota resmi terdaftar di jaringan teknisi VBAT Ponsel.'
                    : 'Status keanggotaan sedang tidak aktif atau telah berakhir.',
                $isActive,
                [
                    'Nomor KTA' => $membership->membership_number,
                    'Nama Anggota' => $this->maskName($name),
                    'Status' => $isActive ? 'Aktif' : ($expires?->isPast() ? 'Kedaluwarsa' : 'Nonaktif'),
                    'Berlaku Hingga' => $expires?->translatedFormat('d M Y') ?? 'Seumur Hidup',
                ]
            ),
            200
        );
    }

    private function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return implode(' ', array_map(function (string $part) {
            if (mb_strlen($part) <= 2) {
                return $part;
            }

            return mb_substr($part, 0, 2).str_repeat('*', max(1, mb_strlen($part) - 2));
        }, $parts));
    }

    private function renderHtml(string $title, string $subtitle, bool $valid, array $rows): string
    {
        $badgeBg = $valid ? '#DCFCE7' : '#FEE2E2';
        $badgeFg = $valid ? '#166534' : '#991B1B';
        $badgeText = $valid ? 'TERVERIFIKASI' : 'TIDAK VALID';
        $rowsHtml = '';
        foreach ($rows as $label => $value) {
            $safeLabel = e($label);
            $safeValue = e((string) $value);
            $rowsHtml .= "<tr><td style=\"padding:10px 0;color:#64748B;font-size:14px;\">{$safeLabel}</td>"
                ."<td style=\"padding:10px 0;color:#0F172A;font-size:14px;font-weight:600;text-align:right;\">{$safeValue}</td></tr>";
        }

        return '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.e($title).' — VBAT Ponsel</title></head>'
            .'<body style="margin:0;background:#F5F7FA;font-family:system-ui,-apple-system,sans-serif;padding:24px;">'
            .'<div style="max-width:480px;margin:32px auto;background:#fff;border:1px solid #E2E8F0;border-radius:16px;padding:24px;">'
            ."<span style=\"display:inline-block;background:{$badgeBg};color:{$badgeFg};padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;\">{$badgeText}</span>"
            .'<h1 style="margin:14px 0 6px;font-size:20px;color:#0F172A;">'.e($title).'</h1>'
            .'<p style="margin:0 0 18px;color:#475569;font-size:14px;line-height:1.5;">'.e($subtitle).'</p>'
            .'<table style="width:100%;border-collapse:collapse;border-top:1px solid #E2E8F0;">'.$rowsHtml.'</table>'
            .'<p style="margin:20px 0 0;color:#94A3B8;font-size:12px;text-align:center;">Verifikasi Resmi · VBAT Ponsel</p>'
            .'</div></body></html>';
    }
}
