<?php
declare(strict_types=1);

/**
 * Bilingual NL + EN translation & hreflang architecture for happyalmere.nl and happyalmere.com.
 */

function happy_locale(): string
{
    $cfg = happy_load_config();
    $loc = strtolower((string) ($cfg['locale'] ?? 'nl'));
    return $loc === 'en' ? 'en' : 'nl';
}

function happy_is_en(): bool
{
    return happy_locale() === 'en';
}

function happy_i18n_catalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [
        'nl' => [
            'site_tagline' => 'Onafhankelijke stadsgids · Almere',
            'default_meta_desc' => 'Ontdek lokale plekken, activiteiten, horeca, kringloop en diensten in alle stadsdelen van Almere — onafhankelijk, snel en zonder tracking.',
            'skip_to_content' => 'Direct naar inhoud',
            'nav_label' => 'Hoofdnavigatie',
            'nav_discover' => 'Ontdekken',
            'nav_events' => 'Agenda',
            'nav_savings' => 'Besparen',
            'nav_services' => 'Diensten',
            'nav_business' => 'Ondernemers',
            'nav_portal' => 'Portaal',
            'nav_moderation' => 'Moderatie',
            'nav_account' => 'Mijn account',
            'nav_login' => 'Inloggen',
            'footer_about' => 'Over HappyAlmere',
            'footer_business' => 'Voor ondernemers',
            'footer_privacy' => 'Privacy',
            'home_title' => 'Haal meer uit jouw Almere',
            'hero_eyebrow' => 'JOUW STAD. JOUW BUURT.',
            'hero_h1_line1' => 'Haal meer uit',
            'hero_h1_line2' => 'jouw Almere.',
            'hero_lead' => 'Ontdek lokale plekken, activiteiten en diensten dichtbij huis.',
            'search_label' => 'Wat zoek je vandaag?',
            'search_placeholder' => 'Bijvoorbeeld: familie, lunch, kringloop, theater',
            'search_btn' => 'Zoeken',
            'search_help' => 'Voer geen persoonsgegevens in.',
            'quick_label' => 'Populair:',
            'section_mood' => 'Waar heb je zin in?',
            'filter_clear' => 'Filter wissen',
            'cat_all' => 'Alles bekijken',
            'district_label' => 'Stadsdeel:',
            'district_all' => 'Alle wijken',
            'section_discover' => 'Ontdek jouw Almere',
            'spot_singular' => 'plek',
            'spot_plural' => 'plekken',
            'provenance' => 'Onafhankelijk lokaal overzicht voor Almere — zonder reclame of tracking.',
            'selected_both' => 'Geselecteerd: {cat} · {dist}',
            'selected_cat' => 'Geselecteerde categorie: {cat}',
            'selected_dist' => 'Geselecteerd stadsdeel: {dist}',
            'show_all' => 'Alles tonen',
            'empty_search' => 'Geen resultaten. Probeer een andere zoekterm.',
            'search_widened' => 'Geen resultaten voor "{q}" met je filter ({filters}). We tonen daarom de resultaten uit heel Almere.',
            'view_all_spots' => 'Alle plekken bekijken',
            'card_local' => 'Lokaal',
            'card_more' => 'Bekijk details →',
            'biz_banner_h2' => 'Ondernemer in Almere?',
            'biz_banner_p' => 'Gratis lokale zichtbaarheid in alle stadsdelen — onafhankelijk en zonder advertenties.',
            'biz_banner_cta' => 'Meer informatie',
            'breadcrumb_label' => 'Broodkruimelpad',
            'breadcrumb_back' => '← Terug naar overzicht',
            'detail_notice' => 'Onafhankelijke lokale vermelding zonder betaalde plaatsing of tracking. Controleer altijd actuele openingstijden via de officiële bron.',
            'detail_correction_lead' => 'Klopt er iets niet of ben je de eigenaar?',
            'detail_claim_link' => 'Claim of wijzig via het portaal',
            'detail_report_link' => 'Meld een correctie of verwijdering →',
            'detail_official_btn' => 'Officiële website ({domain}) ↗',
            'detail_more_in_dist' => 'Meer in {dist}',
            'detail_all_spots' => 'Alle plekken in Almere',
            'detail_fav_saved' => '♥ Bewaard in favorieten',
            'detail_fav_save' => '♡ Bewaar als favoriet',
            'detail_fav_login' => '♡ Log in om te bewaren',
            'detail_related_h2' => 'Meer in {cat}',
            'detail_view_all' => 'Bekijk alles',
            'not_found_title' => 'Pagina niet gevonden',
            'not_found_eyebrow' => '404 · Pagina niet gevonden',
            'not_found_h1' => 'Deze pagina bestaat niet (meer)',
            'not_found_p' => 'De pagina of plek die je zocht is verplaatst, verwijderd of het adres bevat een typfout. Je kunt direct terug naar het overzicht van Almere.',
            'not_found_cta' => 'Terug naar HappyAlmere',
            'not_found_act' => 'Activiteiten bekijken',
            'forbidden_title' => 'Geen toegang',
            'forbidden_eyebrow' => '403 · Geen toegang',
            'forbidden_h1' => 'Je hebt geen rechten voor deze pagina',
            'forbidden_p' => 'Deze pagina is alleen toegankelijk voor beheerders van HappyAlmere.',
            'forbidden_account' => 'Naar mijn account',
            'login_title' => 'Inloggen',
            'login_eyebrow' => 'Mijn HappyAlmere',
            'login_lead' => 'Bewaar je favoriete plekken in Almere of meld je eigen locatie aan via het ondernemersportaal.',
            'field_email' => 'E-mailadres',
            'field_password' => 'Wachtwoord',
            'field_confirm_password' => 'Bevestig wachtwoord',
            'password_hint' => 'Minimaal 12 tekens met hoofdletter, kleine letter en cijfer.',
            'login_register_link' => 'Nog geen account? Gratis registreren →',
            'login_forgot_link' => 'Wachtwoord vergeten?',
            'forgot_title' => 'Wachtwoord vergeten',
            'forgot_lead' => 'Vul het e-mailadres van je account in. We sturen je een link waarmee je een nieuw wachtwoord kiest.',
            'forgot_btn' => 'Stuur herstellink',
            'forgot_sent' => 'Als er een account bij dit e-mailadres hoort, ontvang je binnen enkele minuten een e-mail met een herstellink. Kijk ook in je map met ongewenste e-mail.',
            'forgot_invalid' => 'Vul een geldig e-mailadres in.',
            'forgot_limited' => 'Te veel aanvragen. Probeer het over een kwartier opnieuw.',
            'forgot_back' => 'Terug naar inloggen',
            'reset_title' => 'Nieuw wachtwoord kiezen',
            'reset_lead' => 'Daarna log je opnieuw in, ook op je andere apparaten.',
            'reset_btn' => 'Wachtwoord opslaan',
            'reset_expired' => 'Deze herstellink is verlopen of al gebruikt. Vraag hieronder een nieuwe aan.',
            'reset_done' => 'Je nieuwe wachtwoord is opgeslagen. Je kunt nu inloggen.',
            'reset_mismatch' => 'De nieuwe wachtwoorden komen niet overeen.',
            'reset_mail_subject' => 'Kies een nieuw wachtwoord voor HappyAlmere',
            'reset_mail_body' => "Hallo,\n\nJe hebt een nieuw wachtwoord aangevraagd voor HappyAlmere. Open deze link om het te kiezen:\n\n{link}\n\nDe link werkt één keer en verloopt na {minutes} minuten.\n\nHeb je dit niet aangevraagd? Dan hoef je niets te doen. Je huidige wachtwoord blijft geldig.\n\nHappyAlmere\n",
            'pw_changed_mail_subject' => 'Je HappyAlmere-wachtwoord is gewijzigd',
            'pw_changed_mail_body' => "Hallo,\n\nHet wachtwoord van je HappyAlmere-account is zojuist gewijzigd.\n\nWas jij dit niet? Vraag dan direct een nieuw wachtwoord aan via \"Wachtwoord vergeten?\" op de inlogpagina en mail naar privacy@happyalmere.nl.\n\nHappyAlmere\n",
            'register_title' => 'Account aanmaken',
            'register_eyebrow' => 'Gratis account',
            'register_lead' => 'We vragen alleen je e-mailadres en een sterk wachtwoord. Geen spam, geen tracking, en je kunt je account op elk moment volledig verwijderen.',
            'register_login_link' => 'Al een account? Inloggen →',
            'account_title' => 'Mijn account',
            'account_role_admin' => 'Ingelogd als Beheerder',
            'account_role_user' => 'Ingelogd als Inwoner / Ondernemer',
            'account_logout' => 'Uitloggen',
            'account_manage_spots' => 'Beheer plekken',
            'account_mod_queue' => 'Moderatie-wachtrij',
            'account_fav_h2' => 'Mijn bewaarde plekken',
            'account_fav_empty' => 'Je hebt nog geen plekken in Almere bewaard.',
            'account_fav_cta' => 'Ontdek plekken in Almere',
            'account_fav_remove' => 'Verwijder uit favorieten',
            'account_pw_h2' => 'Wachtwoord wijzigen',
            'account_pw_cur' => 'Huidig wachtwoord',
            'account_pw_new' => 'Nieuw wachtwoord',
            'account_pw_cnf' => 'Bevestig nieuw wachtwoord',
            'account_pw_save' => 'Wachtwoord opslaan',
            'account_del_h2' => 'Account verwijderen (AVG / GDPR)',
            'account_del_p' => 'Wil je stoppen met HappyAlmere? Hiermee verwijder je direct je account en al je opgeslagen favorieten. Dit kan niet ongedaan worden gemaakt.',
            'account_del_label' => 'Bevestig met je wachtwoord',
            'account_del_btn' => 'Definitief verwijderen',
            'portal_title' => 'Ondernemersportaal',
            'portal_eyebrow' => 'Ondernemers & buurtinitiatieven',
            'portal_lead' => 'Meld een nieuwe plek in Almere aan of volg je lopende wijzigingsverzoeken. Elke aanmelding wordt redactioneel gecontroleerd.',
            'portal_new_btn' => '+ Nieuwe plek aanmelden',
            'portal_subs_h2' => 'Mijn aangemelde plekken',
            'portal_subs_empty' => 'Je hebt nog geen plekken aangemeld.',
            'portal_subs_first' => 'Eerste plek aanmelden',
            'portal_claims_h2' => 'Mijn claims & wijzigingsverzoeken',
            'portal_claims_empty' => 'Geen lopende claims. Open een bestaande vermelding in Almere om een eigenaarsclaim of tekstwijziging in te dienen.',
            'lang_switch_label' => 'EN',
            'lang_switch_aria' => 'EN, switch to English (happyalmere.com)',
            'events_title' => 'Agenda Almere — Wat is er te doen',
            'events_eyebrow' => 'WAT IS ER TE DOEN IN ALMERE',
            'events_h1' => 'Almere Agenda & Weekmarkten',
            'events_lead' => 'Lokale markten, buurtactiviteiten, workshops en evenementen in alle stadsdelen — zonder reclame en altijd actueel.',
            'events_upcoming_h2' => 'Komende evenementen',
            'events_recurring_h2' => 'Wekelijks & terugkerend in Almere',
            'events_empty' => 'Geen activiteiten gevonden voor dit filter.',
            'events_submit_cta' => '+ Activiteit aanmelden',
            'events_back' => '← Terug naar agenda',
            'events_venue' => 'Locatie',
            'events_when' => 'Wanneer',
            'events_notice' => 'Onafhankelijke lokale agenderingsvermelding. Controleer altijd actuele tijden, toegang of wijzigingen bij de organisator.',
            'events_manage' => 'Beheer agenda',
            'event_singular' => 'activiteit',
            'event_plural' => 'activiteiten',
            'insights_manage' => 'Statistieken',
            'district_hub_eyebrow' => 'STADSDEELGIDS ALMERE',
            'district_hub_spots_h2' => 'Lokale plekken in {dist}',
            'district_hub_events_h2' => 'Agenda & weekmarkten in {dist}',
            'district_hub_other_h2' => 'Ontdek andere stadsdelen in Almere',
            'home_districts_h2' => 'Ontdek per stadsdeel',
            'verified_owner_badge' => '✓ Geverifieerde lokale eigenaar',
            'portal_owned_h2' => 'Mijn geverifieerde plekken & statistieken',
            'portal_owned_lead' => '100% cookieless dagelijkse tellingen van de afgelopen 30 dagen (geen cookies, geen IP-adressen, bots uitgefilterd).',
            'portal_owned_empty' => 'Nog geen geverifieerde plekken gekoppeld. Zodra jouw aanmelding of eigenaarsclaim is goedgekeurd, verschijnen hier automatisch je weergaven en doorkliks.',
            'badge_free' => 'Gratis toegang',
            'badge_family' => 'Kindvriendelijk',
            'badge_accessible' => 'Rolstoeltoegankelijk',
            'practical_label' => 'Praktische filters:',
            'detail_address' => 'Adres',
            'detail_hours' => 'Openingstijden',
            'detail_directions_btn' => 'Route (OpenStreetMap) ↗',
            'tip_summary' => 'Meld een fout of wijziging (geen account nodig)',
            'tip_lead' => 'Klopt het adres, de website of een openingstijd niet meer? Geef het anoniem door — we slaan geen e-mailadres of persoonsgegevens op.',
            'tip_type_label' => 'Wat klopt er niet?',
            'tip_msg_label' => 'Korte toelichting (min. 10 tekens)',
            'tip_privacy_hint' => 'Noem geen namen, telefoonnummers of andere persoonsgegevens. Tips worden 12 maanden na verwerking verwijderd.',
            'tip_submit_btn' => 'Correctietip versturen',
            'tip_saved' => 'Bedankt! Je correctietip is anoniem ontvangen en staat klaar voor de redactie.',
            'partner_badge' => '★ Lokale partner',
            'partner_featured_h2' => 'Uitgelichte lokale partners in {dist}',
            'partner_featured_note' => 'Lokale partners steunen HappyAlmere zodat de stadsgids voor inwoners 100% gratis en reclamevrij blijft.',
            'partner_manage' => 'Partners',
            'portal_partner_cta' => '★ Word lokale partner',
            'portal_orders_h2' => 'Mijn partner-aanvragen & facturen',
            'portal_orders_empty' => 'Geen lopende partnerpakketten. Steun HappyAlmere optioneel als lokale partner voor een uitgelichte vermelding — zonder reclame of tracking.',
            'nav_guides' => 'Gidsen',
            'guides_eyebrow' => 'THEMAGIDSEN ALMERE',
            'guides_title' => 'Almere Gidsen & Collecties',
            'guides_lead' => 'Samengestelde themagidsen voor inwoners, gezinnen en nieuwkomers — direct filterbaar en altijd zonder advertenties.',
            'guides_home_h2' => 'Populaire themagidsen',
            'guides_other_h2' => 'Meer Almere gidsen ontdekken',
            'guides_all_link' => 'Alle 6 gidsen →',
        ],
        'en' => [
            'site_tagline' => 'Independent City Guide · Almere',
            'default_meta_desc' => 'Discover local spots, activities, dining, thrift shops, and community services across every district of Almere — independent, fast, and tracking-free.',
            'skip_to_content' => 'Skip to main content',
            'nav_label' => 'Main navigation',
            'nav_discover' => 'Discover',
            'nav_events' => 'Events',
            'nav_savings' => 'Save Money',
            'nav_services' => 'Services',
            'nav_business' => 'For Businesses',
            'nav_portal' => 'Portal',
            'nav_moderation' => 'Moderation',
            'nav_account' => 'My Account',
            'nav_login' => 'Sign in',
            'footer_about' => 'About HappyAlmere',
            'footer_business' => 'For Businesses',
            'footer_privacy' => 'Privacy',
            'home_title' => 'Get more out of your Almere',
            'hero_eyebrow' => 'YOUR CITY. YOUR NEIGHBORHOOD.',
            'hero_h1_line1' => 'Get more out of',
            'hero_h1_line2' => 'your Almere.',
            'hero_lead' => 'Discover local places, activities, and services close to home — curated for residents and expats.',
            'search_label' => 'What are you looking for today?',
            'search_placeholder' => 'For example: walking, lunch, thrift, theater, swimming',
            'search_btn' => 'Search',
            'search_help' => 'Please do not enter personal data.',
            'quick_label' => 'Popular:',
            'section_mood' => 'What are you in the mood for?',
            'filter_clear' => 'Clear filter',
            'cat_all' => 'View all',
            'district_label' => 'District:',
            'district_all' => 'All districts',
            'section_discover' => 'Discover your Almere',
            'spot_singular' => 'spot',
            'spot_plural' => 'spots',
            'provenance' => 'Independent local guide for Almere — zero ads, zero tracking.',
            'selected_both' => 'Selected: {cat} · {dist}',
            'selected_cat' => 'Selected category: {cat}',
            'selected_dist' => 'Selected district: {dist}',
            'show_all' => 'Show all',
            'empty_search' => 'No results found. Try a different search term.',
            'search_widened' => 'No results for "{q}" with your filter ({filters}), so we are showing results from all of Almere.',
            'view_all_spots' => 'View all spots',
            'card_local' => 'Local',
            'card_more' => 'View details →',
            'biz_banner_h2' => 'Local business in Almere?',
            'biz_banner_p' => 'Free local visibility across all districts — independent and completely ad-free.',
            'biz_banner_cta' => 'Learn more',
            'breadcrumb_label' => 'Breadcrumb',
            'breadcrumb_back' => '← Back to overview',
            'detail_notice' => 'Independent local listing with no paid placement or tracking. Always check current opening hours on the official website.',
            'detail_correction_lead' => 'Something outdated or are you the owner?',
            'detail_claim_link' => 'Claim or update via portal',
            'detail_report_link' => 'Report a correction or removal →',
            'detail_official_btn' => 'Official website ({domain}) ↗',
            'detail_more_in_dist' => 'More in {dist}',
            'detail_all_spots' => 'All spots in Almere',
            'detail_fav_saved' => '♥ Saved in favorites',
            'detail_fav_save' => '♡ Save as favorite',
            'detail_fav_login' => '♡ Sign in to save',
            'detail_related_h2' => 'More in {cat}',
            'detail_view_all' => 'View all',
            'not_found_title' => 'Page not found',
            'not_found_eyebrow' => '404 · Page not found',
            'not_found_h1' => 'This page does not exist',
            'not_found_p' => 'The page or place you were looking for was moved, removed, or the URL contains a typo. Head back to explore Almere.',
            'not_found_cta' => 'Back to HappyAlmere',
            'not_found_act' => 'Browse activities',
            'forbidden_title' => 'Access denied',
            'forbidden_eyebrow' => '403 · Access denied',
            'forbidden_h1' => 'You do not have permission for this page',
            'forbidden_p' => 'This area is restricted to HappyAlmere administrators.',
            'forbidden_account' => 'Go to my account',
            'login_title' => 'Sign in',
            'login_eyebrow' => 'My HappyAlmere',
            'login_lead' => 'Save your favorite Almere spots or submit your own local place via the business portal.',
            'field_email' => 'Email address',
            'field_password' => 'Password',
            'field_confirm_password' => 'Confirm password',
            'password_hint' => 'At least 12 characters with uppercase, lowercase, and a number.',
            'login_register_link' => 'No account yet? Register for free →',
            'login_forgot_link' => 'Forgot your password?',
            'forgot_title' => 'Forgot your password',
            'forgot_lead' => 'Enter the email address of your account. We will send you a link to choose a new password.',
            'forgot_btn' => 'Send reset link',
            'forgot_sent' => 'If an account belongs to this email address, you will receive a reset link within a few minutes. Please check your spam folder too.',
            'forgot_invalid' => 'Enter a valid email address.',
            'forgot_limited' => 'Too many requests. Please try again in 15 minutes.',
            'forgot_back' => 'Back to sign in',
            'reset_title' => 'Choose a new password',
            'reset_lead' => 'Afterwards you sign in again, on your other devices too.',
            'reset_btn' => 'Save password',
            'reset_expired' => 'This reset link has expired or was already used. Request a new one below.',
            'reset_done' => 'Your new password has been saved. You can sign in now.',
            'reset_mismatch' => 'The new passwords do not match.',
            'reset_mail_subject' => 'Choose a new password for HappyAlmere',
            'reset_mail_body' => "Hello,\n\nYou asked for a new password for HappyAlmere. Open this link to choose it:\n\n{link}\n\nThe link works once and expires after {minutes} minutes.\n\nDidn't ask for this? You don't need to do anything. Your current password stays valid.\n\nHappyAlmere\n",
            'pw_changed_mail_subject' => 'Your HappyAlmere password was changed',
            'pw_changed_mail_body' => "Hello,\n\nThe password of your HappyAlmere account was just changed.\n\nWasn't this you? Request a new password right away via \"Forgot your password?\" on the sign-in page and email privacy@happyalmere.nl.\n\nHappyAlmere\n",
            'register_title' => 'Create account',
            'register_eyebrow' => 'Free account',
            'register_lead' => 'We only ask for your email and a strong password. Zero spam, zero tracking, and you can delete your account anytime.',
            'register_login_link' => 'Already have an account? Sign in →',
            'account_title' => 'My Account',
            'account_role_admin' => 'Signed in as Administrator',
            'account_role_user' => 'Signed in as Resident / Business',
            'account_logout' => 'Sign out',
            'account_manage_spots' => 'Manage listings',
            'account_mod_queue' => 'Moderation queue',
            'account_fav_h2' => 'My saved spots',
            'account_fav_empty' => 'You have not saved any Almere spots yet.',
            'account_fav_cta' => 'Discover spots in Almere',
            'account_fav_remove' => 'Remove from favorites',
            'account_pw_h2' => 'Change password',
            'account_pw_cur' => 'Current password',
            'account_pw_new' => 'New password',
            'account_pw_cnf' => 'Confirm new password',
            'account_pw_save' => 'Save password',
            'account_del_h2' => 'Delete account (GDPR)',
            'account_del_p' => 'Want to leave HappyAlmere? This immediately deletes your account and all saved favorites. This action cannot be undone.',
            'account_del_label' => 'Confirm with your password',
            'account_del_btn' => 'Delete permanently',
            'portal_title' => 'Business Portal',
            'portal_eyebrow' => 'Local businesses & community initiatives',
            'portal_lead' => 'Submit a new place in Almere or track your pending updates. Every submission is editorially reviewed.',
            'portal_new_btn' => '+ Submit new spot',
            'portal_subs_h2' => 'My submitted spots',
            'portal_subs_empty' => 'You have not submitted any spots yet.',
            'portal_subs_first' => 'Submit your first spot',
            'portal_claims_h2' => 'My claims & edit requests',
            'portal_claims_empty' => 'No active claims. Open any Almere listing to submit an ownership claim or text correction.',
            'lang_switch_label' => 'NL',
            'lang_switch_aria' => 'NL, schakel naar Nederlands (happyalmere.nl)',
            'events_title' => 'Almere Events & Weekly Markets',
            'events_eyebrow' => 'WHAT IS ON IN ALMERE',
            'events_h1' => 'Almere Events & Markets',
            'events_lead' => 'Local markets, neighborhood activities, workshops, and upcoming events across every Almere district — ad-free and automatically up to date.',
            'events_upcoming_h2' => 'Upcoming Events',
            'events_recurring_h2' => 'Weekly & Recurring in Almere',
            'events_empty' => 'No upcoming events found for this filter.',
            'events_submit_cta' => '+ Submit an event',
            'events_back' => '← Back to events',
            'events_venue' => 'Venue',
            'events_when' => 'When',
            'events_notice' => "Independent local event listing. Always verify exact hours, tickets, or schedule changes on the organizer's official website.",
            'events_manage' => 'Manage events',
            'event_singular' => 'event',
            'event_plural' => 'events',
            'insights_manage' => 'Insights',
            'district_hub_eyebrow' => 'ALMERE NEIGHBORHOOD GUIDE',
            'district_hub_spots_h2' => 'Local spots in {dist}',
            'district_hub_events_h2' => 'Events & weekly markets in {dist}',
            'district_hub_other_h2' => 'Explore other Almere districts',
            'home_districts_h2' => 'Explore by neighborhood',
            'verified_owner_badge' => '✓ Verified local owner',
            'portal_owned_h2' => 'My verified listings & cookieless insights',
            'portal_owned_lead' => '100% cookieless aggregate stats for the last 30 days (zero cookies, zero IP addresses, bots excluded).',
            'portal_owned_empty' => 'No verified listings linked yet. Once your submission or ownership claim is approved, your views and outbound website clicks will appear here automatically.',
            'badge_free' => 'Free entry',
            'badge_family' => 'Family-friendly',
            'badge_accessible' => 'Wheelchair accessible',
            'practical_label' => 'Practical filters:',
            'detail_address' => 'Address',
            'detail_hours' => 'Hours',
            'detail_directions_btn' => 'Directions (OpenStreetMap) ↗',
            'tip_summary' => 'Report outdated info (no account needed)',
            'tip_lead' => 'Spotted a wrong address, broken website, or updated hours? Send an anonymous tip — we store zero personal data or emails.',
            'tip_type_label' => 'What needs updating?',
            'tip_msg_label' => 'Short note (min. 10 characters)',
            'tip_privacy_hint' => 'Do not include names, phone numbers or other personal data. Tips are deleted 12 months after they are handled.',
            'tip_submit_btn' => 'Send correction tip',
            'tip_saved' => 'Thank you! Your anonymous correction tip has been queued for editorial review.',
            'partner_badge' => '★ Local partner',
            'partner_featured_h2' => 'Featured local partners in {dist}',
            'partner_featured_note' => 'Local partners support HappyAlmere so the city guide stays 100% free, independent, and ad-free for residents.',
            'partner_manage' => 'Partners',
            'portal_partner_cta' => '★ Become a local partner',
            'portal_orders_h2' => 'My partner packages & invoices',
            'portal_orders_empty' => 'No active partner packages yet. Optionally support HappyAlmere as a local partner for a transparent highlight — zero ads or tracking.',
            'nav_guides' => 'Guides',
            'guides_eyebrow' => 'CURATED ALMERE GUIDES',
            'guides_title' => 'Almere Guides & Collections',
            'guides_lead' => 'Editorially curated collections for residents, families, and internationals — fast, local, and 100% ad-free.',
            'guides_home_h2' => 'Popular Almere guides',
            'guides_other_h2' => 'Explore more Almere guides',
            'guides_all_link' => 'All 6 guides →',
        ],
    ];

    return $catalog;
}

function t(string $key, array $vars = []): string
{
    $loc = happy_locale();
    $cat = happy_i18n_catalog();
    $str = $cat[$loc][$key] ?? $cat['nl'][$key] ?? $key;
    foreach ($vars as $k => $v) {
        $str = str_replace('{' . $k . '}', (string) $v, $str);
    }
    return $str;
}

function happy_quick_search_terms(): array
{
    return happy_is_en()
        ? ['walking', 'thrift', 'theater', 'lunch', 'library', 'swimming']
        : ['wandelen', 'kringloop', 'theater', 'lunch', 'bibliotheek', 'zwemmen'];
}

function happy_route_path(string $routeKey, ?string $locale = null, ?string $slug = null): string
{
    $loc = $locale ?? happy_locale();
    return match ($routeKey) {
        'home' => '/',
        'detail' => '/ontdek/' . rawurlencode((string) $slug),
        'events' => $loc === 'en' ? '/events' : '/agenda',
        'event_detail' => ($loc === 'en' ? '/events/' : '/agenda/') . rawurlencode((string) $slug),
        'district' => ($loc === 'en' ? '/district/' : '/wijk/') . rawurlencode((string) $slug),
        'guides' => $loc === 'en' ? '/guides' : '/gids',
        'guide' => function_exists('happy_guide_path_for_tag')
            ? happy_guide_path_for_tag((string) $slug, $loc)
            : (($loc === 'en' ? '/guide/' : '/gids/') . rawurlencode((string) $slug)),
        'about' => $loc === 'en' ? '/about' : '/over',
        'business' => $loc === 'en' ? '/business' : '/ondernemers',
        'privacy' => '/privacy',
        default => '/',
    };
}

function happy_alternate_links(?string $routeKey, ?string $slug = null): array
{
    if ($routeKey === null) {
        return [];
    }
    $cfg = happy_load_config();
    $alts = $cfg['alternate_urls'] ?? [];
    if (!is_array($alts) || $alts === []) {
        return [];
    }

    $result = [];
    foreach (['nl', 'en'] as $loc) {
        if (!empty($alts[$loc]) && is_string($alts[$loc])) {
            $base = rtrim($alts[$loc], '/');
            $result[$loc] = $base . happy_route_path($routeKey, $loc, $slug);
        }
    }
    return $result;
}

function happy_localized_entry(array $entry): array
{
    if (!happy_is_en()) {
        return $entry;
    }
    if (!empty($entry['title_en']) && is_string($entry['title_en'])) {
        $entry['title'] = $entry['title_en'];
    }
    if (!empty($entry['description_en']) && is_string($entry['description_en'])) {
        $entry['description'] = $entry['description_en'];
    }
    return $entry;
}
