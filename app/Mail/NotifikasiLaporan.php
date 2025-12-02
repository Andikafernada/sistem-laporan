<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotifikasiLaporan extends Mailable
{
    use Queueable, SerializesModels;

    public $nama;
    public $pesan;

    // Bagian ini menerima data Nama & Pesan Error
    public function __construct($nama, $pesan)
    {
        $this->nama = $nama;
        $this->pesan = $pesan;
    }

    // Judul Email
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '⚠️ Peringatan: Status Laporan Harian',
        );
    }

    // Menunjuk ke file tampilan (View)
    public function content(): Content
    {
        return new Content(
            view: 'emails.notifikasi',
        );
    }
}