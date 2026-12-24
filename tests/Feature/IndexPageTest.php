<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IndexPageTest extends TestCase
{
    public function test_legacy_addresses_redirect_permanently(): void
    {
        foreach (['/' => '/pl', '/home' => '/pl', '/index' => '/pl', '/strona-glowna' => '/pl', '/about-me' => '/pl/about', '/bio' => '/pl/about', '/services' => '/pl/services', '/uslugi' => '/pl/services', '/contact' => '/pl/contact', '/blog' => '/pl/articles'] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect($new);
        }
    }

    public function test_home_has_server_rendered_content_and_localised_metadata(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $response = $this->get('/'.$locale);
            $response->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee('<h1>'.($locale === 'pl' ? 'Dane wpisujesz raz. Systemy przekazują je dalej.' : 'Enter data once. Let your systems share it.').'</h1>', false)->assertSee('rel="canonical"', false)
                ->assertSee('hreflang="pl"', false)->assertSee('hreflang="en"', false)
                ->assertSee('mailto:igor@jozefowicz.pl', false);
            $response->assertInertia(fn (Assert $page) => $page->component('Site')->where('locale', $locale));
        }
    }

    public function test_home_shows_relevant_work_before_the_offer(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $this->get('/'.$locale)->assertOk()
                ->assertSeeInOrder(['href="#contact"', 'href="#selected-work"', 'id="selected-work"', 'id="webeter"', 'id="globemory"', 'id="vento"', 'id="promptlab"', 'id="problems"', 'id="offerings"', 'id="collaboration"', 'id="testimonial"', 'id="process"', 'id="about"', 'id="larynxai"', 'id="articles"', 'id="contact"'], false)
                ->assertDontSee('id="forcen"', false)
                ->assertDontSee('id="maturainformatyka"', false)
                ->assertDontSee('class="hero-mark"', false)
                ->assertDontSee('class="technology-list"', false)
                ->assertSee('/images/igor-portrait-640.webp', false)
                ->assertDontSee('/images/sculpture.svg', false)
                ->assertInertia(fn (Assert $page) => $page->where('presentation.view', 'home')->where('sections.0.kind', 'project')->where('sections.0.id', 'webeter')->where('sections.1.id', 'globemory')->where('sections.2.id', 'vento')->where('sections.4.id', 'problems'));
        }
    }

    public function test_featured_project_pages_show_the_scope_and_implementation(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            foreach (['webeter' => ['Google Calendar', 'Data Policy Engine'], 'globemory' => ['HEIC', 'MapLibre GL'], 'vento' => ['Algolia', 'Przelewy24'], 'promptlab' => ['IDOR', 'OpenAI Responses API'], 'maturainformatyka' => ['Pyodide', 'sql.js'], 'forcen' => ['Matysart', 'RAG']] as $slug => $details) {
                $this->get("/$locale/projects/$slug")->assertOk()
                    ->assertSeeInOrder($details)
                    ->assertDontSee('id="detail-4"', false)
                    ->assertInertia(fn (Assert $page) => $page->where('presentation.view', 'project-detail')->where('presentation.project.slug', $slug)->has('presentation.project.headline'));
            }
        }
    }

    public function test_services_have_three_entry_points_and_substantial_details_without_self_links(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $this->get("/$locale/services")->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('sections.0.cards', 3)
                    ->where('sections.0.cards.1.href', "/$locale/services/custom-applications#automation-details"));
            foreach (['custom-applications', 'ai-integrations'] as $slug) {
                $this->get("/$locale/services/$slug")->assertOk()
                    ->assertDontSee('href="/'.$locale.'/services/'.$slug.'"', false)
                    ->assertSee('id="first-step"', false)
                    ->assertSee('id="process"', false)
                    ->assertSee('id="related-project"', false)
                    ->assertInertia(fn (Assert $page) => $page
                        ->has('sections', 10)
                        ->where('sections.9.items', json_decode(file_get_contents(resource_path("content/$locale.json")), true)['ui']['contactPrompts']));
            }
            $this->get("/$locale/services/custom-applications")->assertSee('id="automation-details"', false);
            $this->get("/$locale/services/ai-integrations")->assertSee('id="data-access"', false)->assertSee('id="quality"', false);
            $this->get("/$locale/projects/forcen")->assertSee('Matysart');
            $this->get("/$locale/projects/larynxai")->assertSee($locale === 'pl' ? 'klasyfikatorem' : 'classifier');
        }
    }

    public function test_all_public_pages_work_in_both_languages(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            foreach (['services', 'services/custom-applications', 'services/ai-integrations', 'projects', 'projects/webeter', 'projects/globemory', 'projects/vento', 'projects/promptlab', 'projects/maturainformatyka', 'projects/forcen', 'projects/larynxai', 'about', 'contact', 'privacy', 'articles', 'articles/custom-application', 'articles/business-system-integrations'] as $path) {
                $this->get("/$locale/$path")->assertOk()->assertSee("/$locale/services");
            }
        }
    }

    public function test_inertia_navigation_returns_page_data_instead_of_a_document(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $version = $this->get("/$locale")->viewData('page')['version'];
            $this->get("/$locale/projects/forcen", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version ?? ''])
                ->assertOk()
                ->assertHeader('X-Inertia', 'true')
                ->assertJsonPath('component', 'Site')
                ->assertJsonPath('props.locale', $locale)
                ->assertJsonPath('props.presentation.project.slug', 'forcen')
                ->assertDontSee('<!DOCTYPE html>', false);
        }
    }

    public function test_drafts_and_unknown_pages_are_not_public(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $this->get("/$locale/articles/company-ai-assistant")->assertNotFound();
            $this->get("/$locale/articles/first-ai-pilot")->assertNotFound();
            $this->get("/$locale/projects/unknown")->assertNotFound();
            $this->get("/$locale/about/unknown")->assertNotFound();
            $this->get("/$locale/services/unknown")->assertNotFound();
        }
        $this->get('/de')->assertNotFound();
    }

    public function test_privacy_policy_is_linked_and_analytics_waits_for_consent(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $content = json_decode(file_get_contents(resource_path("content/$locale.json")), true);
            $this->get("/$locale")->assertOk()
                ->assertSee('href="/'.$locale.'/privacy"', false)
                ->assertDontSee('<script async src="https://www.googletagmanager.com', false)
                ->assertSee("analytics_storage: 'denied'", false);
            $this->get("/$locale/privacy")->assertOk()
                ->assertSee('<h1>'.e($content['privacy']['title']).'</h1>', false)
                ->assertSeeInOrder(['id="controller"', 'id="email"', 'id="cookies"', 'id="rights"'], false)
                ->assertSee('_ga_LMN39KC4VT')
                ->assertDontSee('id="contact"', false)
                ->assertInertia(fn (Assert $page) => $page->where('description', $content['meta']['privacy']['description']));
        }
    }

    public function test_recommendation_experience_and_collaboration_intro_are_shown(): void
    {
        $this->withoutVite();
        foreach (['pl', 'en'] as $locale) {
            $content = json_decode(file_get_contents(resource_path("content/$locale.json")), true);
            $recommendation = $content['testimonials'][0];
            $this->get("/$locale/about")->assertOk()
                ->assertSeeInOrder(['id="about"', 'id="experience"', 'id="education"', 'id="testimonial"', 'id="contact"'], false)
                ->assertSee('Matysart')->assertSee($recommendation['author'])
                ->assertSee('href="'.$recommendation['href'].'"', false);
            $this->get("/$locale/services")->assertOk()
                ->assertSee('id="testimonial"', false)
                ->assertSee(e($content['business']['collaboration']['intro']), false);
        }
    }

    public function test_sitemap_contains_public_translations_and_excludes_drafts(): void
    {
        $response = $this->get('/sitemap.xml');
        $response->assertOk()->assertHeader('Content-Type', 'application/xml')
            ->assertSee('/pl/projects/vento')->assertSee('/en/privacy')->assertSee('/en/articles/custom-application')
            ->assertDontSee('company-ai-assistant')->assertDontSee('first-ai-pilot');
        $this->assertNotFalse(simplexml_load_string($response->getContent()));
    }
}
