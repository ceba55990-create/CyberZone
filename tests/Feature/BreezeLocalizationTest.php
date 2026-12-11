<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Blog;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BreezeTestCase;

class BreezeLocalizationTest extends BreezeTestCase
{
    #[DataProvider('localizedPages')]
    public function test_breeze_pages_support_ukrainian_and_english(string $locale, string $uri, bool $authenticated, array $texts): void
    {
        app()->setLocale($locale);

        if ($uri === '/dashboard') {
            $this->createNewsTables();
            $this->seed(\Database\Seeders\RbacSeeder::class);
        }

        if ($authenticated) {
            $this->actingAs(User::factory()->unverified()->create());
            if ($uri === '/dashboard') {
                auth()->user()->assignRole('author');
            }
        }

        $response = $this->get($uri)->assertOk()
            ->assertSee('lang="'.$locale.'"', false)
            ->assertSee('CyberZone')
            ->assertSee('href="'.route('home').'"', false);

        foreach ($texts as $text) {
            $response->assertSee($text);
        }
    }

    public static function localizedPages(): array
    {
        return [
            'uk login' => ['uk', '/login', false, ['Увійти', 'Електронна пошта', 'Запам’ятати мене', 'Забули пароль?']],
            'en login' => ['en', '/login', false, ['Log in', 'Email', 'Remember me']],
            'uk register' => ['uk', '/register', false, ['Зареєструватися', 'Ім’я', 'Підтвердження пароля']],
            'en register' => ['en', '/register', false, ['Register', 'Name', 'Confirm Password']],
            'uk forgot' => ['uk', '/forgot-password', false, ['Забули пароль?', 'Надіслати посилання']],
            'en forgot' => ['en', '/forgot-password', false, ['Forgot your password?', 'Email Password Reset Link']],
            'uk reset' => ['uk', '/reset-password/test-token', false, ['Відновити пароль', 'Підтвердження пароля']],
            'en reset' => ['en', '/reset-password/test-token', false, ['Reset Password', 'Confirm Password']],
            'uk confirm' => ['uk', '/confirm-password', true, ['Підтвердження пароля', 'Підтвердити']],
            'en confirm' => ['en', '/confirm-password', true, ['Confirm password', 'Confirm']],
            'uk verify' => ['uk', '/verify-email', true, ['Підтвердження електронної пошти', 'Надіслати лист повторно', 'Вийти']],
            'en verify' => ['en', '/verify-email', true, ['Verify email', 'Resend Verification Email', 'Log Out']],
            'uk dashboard' => ['uk', '/dashboard', true, ['Особистий кабінет', 'Ви увійшли до CyberZone!', 'Профіль', 'Головна']],
            'en dashboard' => ['en', '/dashboard', true, ['Dashboard', "You're logged in!", 'Profile', 'Home']],
            'uk profile' => ['uk', '/profile', true, ['Інформація профілю', 'Змінити пароль', 'Поточний пароль', 'Видалити обліковий запис', 'Скасувати']],
            'en profile' => ['en', '/profile', true, ['Profile Information', 'Update Password', 'Current Password', 'Delete Account', 'Cancel']],
        ];
    }

    public function test_required_registration_errors_are_ukrainian_and_associated_with_inputs(): void
    {
        app()->setLocale('uk');

        $errors = [
            'name' => 'Поле «ім’я» обов’язкове для заповнення.',
            'email' => 'Поле «електронна адреса» обов’язкове для заповнення.',
            'password' => 'Поле «пароль» обов’язкове для заповнення.',
        ];

        $this->from('/register')->post('/register', [])->assertSessionHasErrors($errors);
        $response = $this->get('/register')->assertOk();

        foreach ($errors as $field => $message) {
            $response->assertSee($message)
                ->assertSee('aria-describedby="'.$field.'-error"', false)
                ->assertSee('id="'.$field.'-error"', false);
        }

        $response->assertSee('aria-invalid="true"', false)->assertSee('role="alert"', false);
    }

    #[DataProvider('invalidRegistration')]
    public function test_registration_rule_messages_are_ukrainian(array $input, string $field, string $message): void
    {
        app()->setLocale('uk');
        User::factory()->create(['email' => 'taken@example.test']);

        $this->post('/register', array_replace([
            'name' => 'Гравець',
            'email' => 'new@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $input))->assertSessionHasErrors([$field => $message]);
    }

    public static function invalidRegistration(): array
    {
        return [
            'email format' => [['email' => 'invalid'], 'email', 'Поле «електронна адреса» має містити коректну електронну адресу.'],
            'lowercase' => [['email' => 'NEW@example.test'], 'email', 'Поле «електронна адреса» має містити лише малі літери.'],
            'unique' => [['email' => 'taken@example.test'], 'email', 'Таке значення поля «електронна адреса» вже використовується.'],
            'confirmed' => [['password_confirmation' => 'different'], 'password', 'Підтвердження поля «пароль» не збігається.'],
            'minimum' => [['password' => 'short', 'password_confirmation' => 'short'], 'password', 'Поле «пароль» має містити щонайменше 8 символів.'],
            'maximum' => [['name' => str_repeat('a', 256)], 'name', 'Поле «ім’я» має містити не більше 255 символів.'],
            'string' => [['name' => ['invalid']], 'name', 'Поле «ім’я» має бути текстом.'],
        ];
    }

    public function test_invalid_login_message_is_ukrainian_and_visible(): void
    {
        app()->setLocale('uk');

        $this->from('/login')->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'Невірна електронна адреса або пароль.']);

        $this->get('/login')->assertSee('Невірна електронна адреса або пароль.');
        $this->assertGuest();
    }

    public function test_login_throttle_message_is_ukrainian(): void
    {
        app()->setLocale('uk');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Забагато спроб входу. Спробуйте ще раз через', session('errors')->first('email'));
        $this->assertStringNotContainsString(':seconds', session('errors')->first('email'));
    }

    public function test_password_confirmation_failure_is_ukrainian(): void
    {
        app()->setLocale('uk');

        $this->actingAs(User::factory()->create())->post('/confirm-password', ['password' => 'wrong'])
            ->assertSessionHasErrors(['password' => 'Вказаний пароль неправильний.']);
    }

    public function test_forgot_password_validates_email_in_ukrainian(): void
    {
        app()->setLocale('uk');

        $this->post('/forgot-password', ['email' => 'invalid'])
            ->assertSessionHasErrors(['email' => 'Поле «електронна адреса» має містити коректну електронну адресу.']);
    }

    public function test_unknown_password_reset_user_message_is_ukrainian(): void
    {
        app()->setLocale('uk');

        $this->post('/forgot-password', ['email' => 'missing@example.test'])
            ->assertSessionHasErrors(['email' => 'Користувача з такою електронною адресою не знайдено.']);
    }

    public function test_reset_link_success_and_throttle_messages_are_ukrainian(): void
    {
        app()->setLocale('uk');
        Notification::fake();
        $user = User::factory()->create();

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', 'Посилання для відновлення пароля надіслано на вашу електронну адресу.');

        $this->get('/forgot-password')->assertSee('Посилання для відновлення пароля надіслано на вашу електронну адресу.')
            ->assertSee('role="status"', false);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHasErrors(['email' => 'Зачекайте, перш ніж повторити спробу.']);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_invalid_reset_token_message_is_ukrainian(): void
    {
        app()->setLocale('uk');
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'email' => $user->email, 'token' => 'invalid',
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors(['email' => 'Це посилання для відновлення пароля недійсне.']);
    }

    public function test_successful_password_reset_status_is_ukrainian(): void
    {
        app()->setLocale('uk');
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'email' => $user->email, 'token' => Password::createToken($user),
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertRedirectToRoute('login')->assertSessionHas('status', 'Ваш пароль змінено.');
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_profile_validation_and_named_password_bag_are_localized(): void
    {
        app()->setLocale('uk');
        $this->actingAs(User::factory()->create());

        $this->patch('/profile', ['name' => '', 'email' => 'invalid'])
            ->assertSessionHasErrors(['name' => 'Поле «ім’я» обов’язкове для заповнення.']);

        $this->from('/profile')->put('/password', [
            'current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Поточний пароль неправильний.']);

        $this->get('/profile')->assertSee('Поточний пароль неправильний.')
            ->assertSee('aria-describedby="update_password_current_password-error"', false);
    }

    public function test_account_deletion_error_keeps_the_localized_modal_open(): void
    {
        app()->setLocale('uk');
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'wrong'])
            ->assertSessionHasErrorsIn('userDeletion', ['password' => 'Поточний пароль неправильний.']);

        $this->get('/profile')->assertSee('Поточний пароль неправильний.')
            ->assertSee('aria-describedby="password-error"', false)
            ->assertSee('aria-labelledby="confirm-user-deletion-title"', false)
            ->assertSee('style="display: block;"', false);
        $this->assertNotNull($user->fresh());
    }

    public function test_english_server_messages_remain_available(): void
    {
        app()->setLocale('en');

        $this->post('/login', [])->assertSessionHasErrors(['email' => 'The email field is required.']);
        $this->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->post('/forgot-password', ['email' => 'missing@example.test'])
            ->assertSessionHasErrors(['email' => "We can't find a user with that email address."]);
    }

    #[DataProvider('newsLanguages')]
    public function test_news_query_language_is_independent_of_breeze_locale(string $appLocale, string $newsLocale): void
    {
        app()->setLocale($appLocale);
        $this->seed(\Database\Seeders\RbacSeeder::class);
        $this->actingAs(User::factory()->create());
        auth()->user()->assignRole('admin');

        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }

        $blog = Blog::create(['title' => 'Українська новина', 'description' => 'Опис новини', 'text' => 'Текст новини']);
        $blog->translations()->create(['locale' => 'en', 'title' => 'English news', 'description' => 'News description', 'text' => 'News text']);
        $expected = $newsLocale === 'uk' ? 'Українська новина' : 'English news';

        foreach (['blog.index', 'blog.show', 'blog.admin'] as $route) {
            $params = $route === 'blog.show' ? ['blog' => $blog, 'lang' => $newsLocale] : ['lang' => $newsLocale];
            $this->get(route($route, $params))->assertOk()->assertSee($expected)->assertViewHas('lang', $newsLocale);
            $this->assertSame($appLocale, app()->getLocale());
        }
    }

    public static function newsLanguages(): array
    {
        return [
            'uk UI uk news' => ['uk', 'uk'],
            'uk UI en news' => ['uk', 'en'],
            'en UI uk news' => ['en', 'uk'],
            'en UI en news' => ['en', 'en'],
        ];
    }

    #[DataProvider('localizedNotifications')]
    public function test_email_notifications_are_localized_without_changing_authentication(string $locale, string $type, string $subject, string $text): void
    {
        app()->setLocale($locale);
        $user = User::factory()->create();
        $notification = $type === 'reset' ? new ResetPassword('test-token') : new VerifyEmail;
        $mail = $notification->toMail($user);

        $this->assertSame($subject, $mail->subject);
        $this->assertStringContainsString($text, $mail->render());
    }

    public static function localizedNotifications(): array
    {
        return [
            'uk reset' => ['uk', 'reset', 'Відновлення пароля CyberZone', 'Це посилання для відновлення пароля діятиме 60 хв.'],
            'en reset' => ['en', 'reset', 'Reset Password Notification', 'This password reset link will expire in 60 minutes.'],
            'uk verify' => ['uk', 'verify', 'Підтвердити електронну адресу', 'Натисніть кнопку нижче, щоб підтвердити свою електронну адресу.'],
            'en verify' => ['en', 'verify', 'Verify Email Address', 'Please click the button below to verify your email address.'],
        ];
    }
}
