<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Category;
use App\Models\Faq;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * @tags Shared - Platform Chatbot
 */
class ChatbotController extends Controller
{
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'module' => ['nullable', 'in:business,realstate,sharing,living'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:1000'],
        ]);

        $module = $validated['module'] ?? 'business';
        $userMessage = trim($validated['message']);
        $history = $validated['history'] ?? [];

        $context = $this->buildPlatformContext($module, $userMessage);
        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model', 'gemini-2.5-flash');

        if (! $apiKey) {
            return response()->json([
                'data' => [
                    'reply' => $this->fallbackReply($userMessage, $context),
                    'source' => 'fallback',
                ],
            ]);
        }

        $systemInstruction = implode("\n", [
            'You are "Liviq Assistant", the official AI support and directory guide for the Liviq Business platform.',
            'STRICT SCOPE RULE:',
            '- You MUST ONLY answer questions related to the Liviq platform, its features, listed businesses, categories, FAQs, claiming a business, business verification, booking appointments, leaving reviews, user/business accounts, and contacting Liviq.',
            '- If the user asks anything NOT related to the Liviq platform (such as general coding, math, politics, recipes, movies, medical/legal advice, or general trivia), politely refuse in 1-2 sentences and invite them to ask about Liviq Business.',
            '- Never invent businesses, phone numbers, addresses, or policies that are not in the platform context below.',
            '- Keep answers concise, friendly, and well-structured. When mentioning pages, you may reference paths like /categories, /faqs, /contact, /auth, /dashboard, or /businesses/{slug}.',
            '',
            '=== LIVIQ PLATFORM CONTEXT ===',
            $context['prompt_text'],
        ]);

        $contents = [];
        foreach ($history as $turn) {
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['content']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userMessage]],
        ];

        try {
            $client = Http::timeout(20);
            if (app()->isLocal()) {
                $client = $client->withoutVerifying();
            }

            $response = $client->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemInstruction]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 500,
                    ],
                ]
            );

            if ($response->ok()) {
                $reply = $response->json('candidates.0.content.parts.0.text');
                if (is_string($reply) && trim($reply) !== '') {
                    return response()->json([
                        'data' => [
                            'reply' => trim($reply),
                            'source' => 'gemini',
                        ],
                    ]);
                }
            }

            Log::warning('Gemini chatbot non-OK response', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("Gemini chatbot exception: {$e->getMessage()}");
        }

        return response()->json([
            'data' => [
                'reply' => $this->fallbackReply($userMessage, $context),
                'source' => 'fallback',
            ],
        ]);
    }

    protected function buildPlatformContext(string $module, string $userMessage): array
    {
        $settings = SiteSetting::where('module', $module)->pluck('value', 'key');
        $categories = Category::where('module', $module)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->limit(25)
            ->get(['name', 'slug']);

        $faqs = Faq::where('module', $module)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->limit(15)
            ->get(['question', 'answer']);

        $keywords = collect(preg_split('/\s+/', strtolower($userMessage)))
            ->map(fn ($w) => preg_replace('/[^a-z0-9]/', '', $w))
            ->filter(fn ($w) => strlen($w) >= 3 && ! in_array($w, ['the', 'and', 'for', 'how', 'what', 'can', 'are', 'you', 'with', 'this', 'that', 'from', 'liviq', 'business', 'businesses'], true))
            ->take(4)
            ->values();

        $businesses = Business::with('category:id,name')
            ->where('is_active', true)
            ->when($keywords->isNotEmpty(), function ($q) use ($keywords) {
                $q->where(function ($sub) use ($keywords) {
                    foreach ($keywords as $kw) {
                        $sub->orWhere('name', 'like', "%{$kw}%")
                            ->orWhere('full_address', 'like', "%{$kw}%")
                            ->orWhere('description', 'like', "%{$kw}%");
                    }
                });
            })
            ->limit(6)
            ->get(['id', 'name', 'slug', 'category_id', 'full_address', 'phone', 'verification_status', 'is_claimed']);

        $lines = [
            'Platform Name: ' . ($settings['site_name'] ?? 'Liviq Business'),
            'Support Email: ' . ($settings['email'] ?? 'Not specified') . ' | Phone: ' . ($settings['phone'] ?? 'Not specified') . ' | Address: ' . ($settings['address'] ?? 'Nepal'),
            'Key Pages & Features:',
            '- Browse Categories: /categories | All FAQs: /faqs | Blogs: /blogs | Contact Us: /contact',
            '- Sign In / Register (Email, Google, Phone OTP): /auth',
            '- Business Owner Dashboard: /dashboard (manage business profile, KYC verification, services, 9:16 stories, appointments, reviews, support tickets)',
            '- Claiming a Business: On any unclaimed business page (/businesses/{slug}), click "Claim This Business", fill in your contact/role/PAN/registration/proof details, and submit. Once Superadmin approves, it links to your account.',
            '- Booking Appointments & Reviews: Available on verified/active business pages (/businesses/{slug}).',
            '',
            'Available Categories: ' . ($categories->map(fn ($c) => "{$c->name} (/categories/{$c->slug})")->implode(', ') ?: 'None yet'),
            '',
            'FAQs:',
        ];

        foreach ($faqs as $faq) {
            $lines[] = "Q: {$faq->question}\nA: {$faq->answer}";
        }

        if ($businesses->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Matching Businesses on Liviq:';
            foreach ($businesses as $b) {
                $lines[] = sprintf(
                    '- %s (/businesses/%s) | Category: %s | Address: %s | Status: %s | Claimed: %s',
                    $b->name,
                    $b->slug,
                    $b->category?->name ?? 'General',
                    $b->full_address ?? 'Nepal',
                    $b->verification_status,
                    $b->is_claimed ? 'Yes' : 'No (Unclaimed)'
                );
            }
        }

        return [
            'prompt_text' => implode("\n", $lines),
            'categories' => $categories,
            'faqs' => $faqs,
            'businesses' => $businesses,
        ];
    }

    protected function fallbackReply(string $message, array $context): string
    {
        $lower = strtolower($message);
        $platformTerms = ['liviq', 'business', 'claim', 'verify', 'verification', 'appointment', 'book', 'review', 'category', 'categories', 'faq', 'contact', 'register', 'login', 'account', 'dashboard', 'service', 'story', 'stories', 'nepal', 'hello', 'hi', 'help'];

        $isPlatformQuery = $context['businesses']->isNotEmpty();
        foreach ($platformTerms as $term) {
            if (str_contains($lower, $term)) {
                $isPlatformQuery = true;
                break;
            }
        }

        if (! $isPlatformQuery) {
            return "I'm Liviq Assistant and can only help with questions about the Liviq Business platform—such as finding businesses, claiming a listing, verification, booking appointments, or using your account.";
        }

        if (str_contains($lower, 'claim')) {
            return 'To claim a business on Liviq, open the business page (/businesses/{slug}), click "Claim This Business", and submit your name, email, phone, role, and verification details/documents. Once Superadmin approves your claim, the business will appear in your dashboard (/dashboard).';
        }

        if (str_contains($lower, 'verif')) {
            return 'Business verification is managed from your Business Dashboard (/dashboard/businesses). Complete your business profile and upload your PAN/VAT, registration certificate, and owner documents. Superadmin reviews them from pending -> ongoing -> verified.';
        }

        if (str_contains($lower, 'categor')) {
            $names = $context['categories']->pluck('name')->take(10)->implode(', ');
            return $names
                ? "You can browse all categories at /categories. Some available categories include: {$names}."
                : 'You can browse all available business categories at /categories.';
        }

        if ($context['businesses']->isNotEmpty()) {
            $first = $context['businesses']->first();
            return "Here is a matching business on Liviq: {$first->name} ({$first->full_address}). View it at /businesses/{$first->slug}.";
        }

        return 'Welcome to Liviq Business! You can ask me about finding businesses, claiming an unclaimed listing, business verification, booking appointments, categories (/categories), FAQs (/faqs), or contacting support (/contact).';
    }
}
