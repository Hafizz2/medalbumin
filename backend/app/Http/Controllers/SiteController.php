<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Note;
use App\Models\Paper;
use App\Models\Plan;
use App\Models\Question;
use App\Models\University;
use App\Models\User;
use App\Models\Video;
use App\Services\AccountDeletion;
use App\Services\EmailCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function home(): View
    {
        $data = Cache::remember('site.home.v2', now()->addMinutes(15), fn () => [
            'questions' => Question::query()->published()->count(),
            'papers' => Paper::query()->published()->count(),
            'notes' => Note::query()->published()->count(),
            'videos' => Video::query()->published()->count(),
            'students' => User::query()->students()->where('is_guest', false)->count(),
            'universities' => University::query()->whereHas('users')->count(),
            'departments' => Department::query()->active()->withCount(['questions' => fn ($q) => $q->published()])->get()
                ->map(fn ($d) => ['name' => $d->name, 'icon' => $d->icon, 'bg' => $d->color_bg, 'ink' => $d->color_ink, 'questions' => $d->questions_count, 'audience' => $d->audience])->all(),
            'plans' => Plan::query()->active()->where('price', '>', 0)->get()
                ->map(fn ($p) => ['name' => $p->name, 'note' => $p->note ?: $p->durationLabel(), 'badge' => $p->badge, 'price' => (float) $p->price])->all(),
            'years' => Paper::query()->published()->whereNotNull('year')->selectRaw('MIN(year) a, MAX(year) b')->first()?->only(['a', 'b']),
        ]);

        return view('site.home', $data);
    }

    /** Public pricing page: plans from Admin → Payments, and what Free vs Premium includes. */
    public function pricing(): View
    {
        $data = Cache::remember('site.pricing.'.app()->getLocale(), now()->addMinutes(10), function () {
            $q = Question::query()->published();
            $papers = Paper::query()->published();

            return [
                'compare' => [
                    ['Exam questions with explanations', number_format((clone $q)->where('is_free', true)->count()), number_format((clone $q)->count())],
                    ['Past exam papers', number_format((clone $papers)->where('is_premium', false)->count()), number_format((clone $papers)->count())],
                    ['Official notes', number_format(Note::query()->published()->where('visibility', 'all')->count()), number_format(Note::query()->published()->count())],
                    ['Video lessons', number_format(Video::query()->published()->where('access', 'free')->count()), number_format(Video::query()->published()->count())],
                    ['Timed mock exams', 'Free questions', 'Unlimited'],
                    ['National grand mocks & leaderboard', 'Free mocks', 'All mocks'],
                    ['Flashcards with spaced repetition', true, true],
                    ['Progress tracking & study plan', true, true],
                    ['Residency match predictor', true, true],
                    ['Discussion & faculty answers', true, true],
                ],
                'freeQuestions' => (clone $q)->where('is_free', true)->count(),
            ];
        });

        return view('site.pricing', $data + [
            'plans' => Plan::query()->active()->where('price', '>', 0)->get(),
            'online' => (bool) config('services.chapa.secret_key'),
        ]);
    }

    public function privacy(): View
    {
        return view('site.privacy');
    }

    public function terms(): View
    {
        return view('site.terms');
    }

    public function deleteAccount(Request $request): View
    {
        return view('site.delete-account', ['email' => $request->session()->get('delete.email'), 'done' => session('deleted')]);
    }

    /** The account's own email gets a 6-digit code. Same answer whether or not the email has an account. */
    public function deleteAccountCode(Request $request, EmailCodeService $codes): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = EmailCodeService::normalize($request->input('email'));
        $user = $this->deletableUser($email);
        if ($user) {
            $codes->send($email, 'delete', null, $user->name, $request->ip());
        }
        $request->session()->put('delete.email', $email);

        return back()->with('status', 'If an account uses '.EmailCodeService::mask($email).', we have emailed it a 6-digit code. Check your spam folder too.');
    }

    public function deleteAccountConfirm(Request $request, EmailCodeService $codes, AccountDeletion $deletion): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $email = $request->session()->get('delete.email') ?? throw ValidationException::withMessages(['code' => 'Start again by entering your email.']);

        $row = $codes->verify($email, 'delete', $request->input('code'));
        $user = $this->deletableUser($email) ?? throw ValidationException::withMessages(['code' => 'The code is not correct.']);
        $codes->consume($row);
        $deletion->delete($user);
        $request->session()->forget('delete.email');

        return redirect()->route('legal.delete-account')->with('deleted', true);
    }

    /** Student accounts only; staff accounts are removed by an admin. */
    private function deletableUser(string $email): ?User
    {
        return User::query()->where('email', $email)->where('is_staff', false)->first();
    }

    public function sitemap(): Response
    {
        $urls = [route('home'), route('pricing'), route('legal.privacy'), route('legal.terms'), route('legal.delete-account')];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml .= '<url><loc>'.e($u).'</loc><changefreq>weekly</changefreq></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml']);
    }
}
