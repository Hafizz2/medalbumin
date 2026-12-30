@extends('site.layout')
@section('title', 'Privacy policy · MedAlbumin')
@section('description', 'How MedAlbumin collects, uses and protects your data.')
@section('content')
<article class="max-w-3xl mx-auto px-4 pt-14 prose-note text-[15px]">
    <h1 class="font-display text-4xl font-semibold tracking-[-0.03em] mb-2">Privacy policy</h1>
    <p class="text-muted">Last updated {{ now()->format('j F Y') }}</p>

    <h2>Who we are</h2>
    <p>MedAlbumin (“we”) provides an exam-preparation app, web app and website for residents, medical students and high school students. Contact us at <a href="mailto:{{ config('services.support.email') }}">{{ config('services.support.email') }}</a>.</p>

    <h2>What we collect</h2>
    <ul>
        <li><strong>Account details</strong>: your name and email and a password (stored only as a secure hash) if you sign up by email; your Telegram ID, name, username and phone number if you sign in with Telegram; your Apple ID and email if you sign in with Apple; your phone number if you sign in by code; and your study category, university, program, study year, target exam and profile picture if you add them. If you try the app without an account, we keep your answers under an anonymous guest ID so they can move to your account if you sign up.</li>
        <li><strong>Study activity</strong>: answers, scores, time spent, bookmarks, flashcard reviews, notes you write, video progress and discussion posts.</li>
        <li><strong>Device details</strong>: a device identifier, device name, platform and app version (to keep your account to two devices), and a push-notification token if you allow notifications on your phone. If you turn on notifications in the web app, your browser’s push address and keys for that browser.</li>
        <li><strong>Payments</strong>: plan, amount, payment method and reference. Card and wallet details are handled by the payment provider (Chapa, Telebirr, CBE Birr), not stored by us. If you pay by transfer on our website, the order code, transaction number and the payment screenshot you upload. Screenshots are kept privately and seen only by you and our payment team.</li>
        <li><strong>Emails and Telegram messages</strong>: when you create an account, and once after you finish your free questions, we send you a personal link to your payment page on our website, by email, or by a message from our Telegram bot if you signed in with Telegram and have no email with us. The link works for 7 days and only opens that page. We also tell you there when a payment is approved or needs fixing. The Telegram bot only messages you because you allowed it when signing in; you can block it in Telegram at any time.</li>
        <li><strong>Student ID</strong>: only if you upload it for a student discount.</li>
    </ul>

    <h2>How we use it</h2>
    <ul>
        <li>To run your account, sync your progress across your devices and show your statistics.</li>
        <li>To build your study plan, flashcard schedule and weak-area suggestions.</li>
        <li>To rank grand mocks. Leaderboards show your first name, last initial and university.</li>
        <li>To process payments and activate your plan.</li>
        <li>To send notifications you can turn off at any time in the app or your phone settings.</li>
        <li>To improve questions (for example, finding questions most students find confusing). This uses combined statistics.</li>
    </ul>
    <p>We do not sell your personal data and we do not show third-party advertising.</p>

    <h2>Who we share it with</h2>
    <p>Only with services needed to run MedAlbumin: our hosting provider, our email provider, Telegram (sign-in and bot messages), the SMS provider that sends sign-in codes, payment providers, Expo / Apple / Google to deliver phone push notifications, and your browser’s push service (for example Google, Mozilla, Apple or Microsoft) for web app notifications. They may only use the data to provide their service to us.</p>

    <h2>How long we keep it</h2>
    <p>While your account is open. When you delete your account we erase your profile, notes, progress, devices and uploaded images. Payment records are kept without your name or phone number for accounting and tax law.</p>

    <h2>Your choices</h2>
    <ul>
        <li>Edit your profile in the app at any time.</li>
        <li>Delete your account in the app (Profile → Delete account) or on <a href="{{ route('legal.delete-account', request()->boolean('embed') ? ['embed' => 1] : []) }}">this page</a>.</li>
        <li>Ask for a copy of your data by emailing us.</li>
    </ul>

    <h2>Security</h2>
    <p>Data is sent over encrypted connections (HTTPS). Receipts and student IDs are stored privately and only reviewed by authorised staff, who must use 2-step login.</p>

    <h2>Children</h2>
    <p>MedAlbumin is for university students and is not directed at children under 13.</p>

    <h2>Changes</h2>
    <p>We will post any changes on this page and tell you in the app if they are significant.</p>
</article>
@endsection
