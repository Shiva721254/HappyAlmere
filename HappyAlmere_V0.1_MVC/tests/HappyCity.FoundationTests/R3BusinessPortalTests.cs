using System.Collections.Concurrent;
using System.Net;
using System.Text.RegularExpressions;
using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Domain;
using HappyCity.Infrastructure.Identity;
using HappyCity.Infrastructure.Portal;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Identity;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.Extensions.Configuration;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.DependencyInjection.Extensions;

namespace HappyCity.FoundationTests;

public sealed class R3BusinessPortalTests
{
    private const string OwnerSecret = "AlmereOwner2026Ok";
    private const string OtherSecret = "AlmereOther2026Ok";
    private const string AdminSecret = "AlmereAdmin2026Ok";

    [Theory]
    [InlineData("/portal")]
    [InlineData("/portal/aanmelden")]
    [InlineData("/portal/claim/wandeling")]
    [InlineData("/admin/moderatie")]
    public async Task R3_routes_return_404_without_cookies_when_disabled(string path)
    {
        await using var factory = new FoundationFactory();
        using var client = factory.HttpsClient();
        using var response = await client.GetAsync(path);
        Assert.Equal(HttpStatusCode.NotFound, response.StatusCode);
        Assert.False(response.Headers.TryGetValues("Set-Cookie", out _));
    }

    [Fact]
    public void Catalog_moderator_connection_requires_dedicated_role_and_verified_tls()
    {
        Assert.Throws<InvalidOperationException>(() =>
            PostgresCatalogModerationPublisher.RequireModeratorConnection("Host=localhost;Username=happy_catalog_moderator;SSL Mode=Disable"));
        Assert.Throws<InvalidOperationException>(() =>
            PostgresCatalogModerationPublisher.RequireModeratorConnection("Host=localhost;Username=happy_app;SSL Mode=VerifyFull"));
        var ok = PostgresCatalogModerationPublisher.RequireModeratorConnection("Host=localhost;Database=happyalmere;Username=happy_catalog_moderator;SSL Mode=VerifyFull");
        Assert.Contains("happy_catalog_moderator", ok);
    }

    [Fact]
    public async Task End_to_end_submission_idor_protection_and_admin_moderation_publish()
    {
        await using var factory = new R3PortalFactory();

        // Unauthenticated users redirected to login
        using var anonClient = factory.CreateCookieClient();
        using var anonPortal = await anonClient.GetAsync("/portal");
        Assert.Equal(HttpStatusCode.Redirect, anonPortal.StatusCode);
        Assert.Contains("/account/login", anonPortal.Headers.Location?.ToString());

        // 1. Register User A (business owner)
        using var ownerClient = factory.CreateCookieClient();
        await RegisterAsync(ownerClient, "ondernemer@almere.test", OwnerSecret);

        // Non-admin user hitting /admin/moderatie is forbidden (redirected to /account/denied -> 403)
        using var forbidden = await ownerClient.GetAsync("/admin/moderatie");
        Assert.Equal(HttpStatusCode.Redirect, forbidden.StatusCode);
        Assert.Contains("/account/denied", forbidden.Headers.Location?.ToString());
        using var deniedPage = await ownerClient.GetAsync("/account/denied");
        Assert.Equal(HttpStatusCode.Forbidden, deniedPage.StatusCode);

        // 2. User A submits a new Almere venue
        var submitHtml = await ownerClient.GetStringAsync("/portal/aanmelden");
        var submitToken = ExtractToken(submitHtml);
        using var submitPost = await ownerClient.PostAsync("/portal/aanmelden", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = submitToken,
            ["Title"] = "Koffiebar Weerwater",
            ["Category"] = DiscoveryCategories.Food,
            ["District"] = "Almere Stad",
            ["Description"] = "Gezellige lokale koffiebar met vers gebak direct aan het Weerwater in Almere Stad.",
            ["OfficialDomain"] = "https://www.koffiebarweerwater.nl/",
            ["ContactNote"] = "Ik ben de eigenaar"
        }));
        Assert.Equal(HttpStatusCode.Redirect, submitPost.StatusCode);

        var ownerPortal = await ownerClient.GetStringAsync("/portal");
        Assert.Contains("Koffiebar Weerwater", ownerPortal);
        Assert.Contains("In behandeling", ownerPortal);
        var submissionId = factory.PortalRepo.AllSubmissions().Single().Id;

        // 3. IDOR check: User B CANNOT withdraw User A's submission!
        using var otherClient = factory.CreateCookieClient();
        await RegisterAsync(otherClient, "andere@almere.test", OtherSecret);
        var otherPortal = await otherClient.GetStringAsync("/portal");
        Assert.DoesNotContain("Koffiebar Weerwater", otherPortal);
        var otherCsrf = ExtractToken(await otherClient.GetStringAsync("/portal/aanmelden"));
        using var idorWithdraw = await otherClient.PostAsync($"/portal/submissions/{submissionId}/withdraw", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = otherCsrf
        }));
        Assert.Equal(HttpStatusCode.NotFound, idorWithdraw.StatusCode);
        Assert.Equal(PortalStatuses.Pending, factory.PortalRepo.AllSubmissions().Single().Status);

        // 4. Admin logs in and approves submission -> publishes live to discovery catalog!
        using var adminClient = factory.CreateCookieClient();
        await LoginAsync(adminClient, "admin@almere.test", AdminSecret);

        var modHtml = await adminClient.GetStringAsync("/admin/moderatie");
        Assert.Contains("Koffiebar Weerwater", modHtml);
        var approveToken = ExtractToken(modHtml);
        using var approvePost = await adminClient.PostAsync($"/admin/moderatie/submission/{submissionId}/approve", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = approveToken,
            ["moderatorNote"] = "Gecontroleerd en goedgekeurd."
        }));
        Assert.Equal(HttpStatusCode.Redirect, approvePost.StatusCode);
        Assert.Contains("status=sub_approved", approvePost.Headers.Location?.ToString());

        // Owner now sees Approved + live link; public /ontdek/koffiebar-weerwater is live!
        var ownerPortalAfter = await ownerClient.GetStringAsync("/portal");
        Assert.Contains("Goedgekeurd", ownerPortalAfter);
        Assert.Contains("/ontdek/koffiebar-weerwater", ownerPortalAfter);

        using var liveDetail = await anonClient.GetAsync("/ontdek/koffiebar-weerwater");
        Assert.Equal(HttpStatusCode.OK, liveDetail.StatusCode);
        var liveDetailHtml = await liveDetail.Content.ReadAsStringAsync();
        Assert.Contains("Koffiebar Weerwater", liveDetailHtml);
        Assert.Contains("href=\"https://koffiebarweerwater.nl\"", liveDetailHtml);

        // 5. Claim + rejection workflow
        var claimForm = await ownerClient.GetStringAsync("/portal/claim/wandeling");
        using var claimPost = await ownerClient.PostAsync("/portal/claim/wandeling", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(claimForm),
            ["ClaimantRole"] = "Beheerder",
            ["ProposedChanges"] = "Graag toevoegen dat de route rolstoelvriendelijk is."
        }));
        Assert.Equal(HttpStatusCode.Redirect, claimPost.StatusCode);
        var claimId = factory.PortalRepo.AllClaims().Single().Id;

        var modHtml2 = await adminClient.GetStringAsync("/admin/moderatie");
        using var rejectClaim = await adminClient.PostAsync($"/admin/moderatie/claim/{claimId}/reject", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(modHtml2),
            ["moderatorNote"] = "Onvoldoende bronvermelding."
        }));
        Assert.Equal(HttpStatusCode.Redirect, rejectClaim.StatusCode);

        var ownerPortalFinal = await ownerClient.GetStringAsync("/portal");
        Assert.Contains("Afgewezen", ownerPortalFinal);
        Assert.Contains("Onvoldoende bronvermelding.", ownerPortalFinal);
    }

    [Fact]
    public async Task Demoted_admin_loses_admin_access_in_existing_session()
    {
        await using var factory = new R3PortalFactory();
        using var adminClient = factory.CreateCookieClient();
        await LoginAsync(adminClient, "admin@almere.test", AdminSecret);

        using var before = await adminClient.GetAsync("/admin/moderatie");
        Assert.Equal(HttpStatusCode.OK, before.StatusCode);

        // Demote the admin outside this session (as another admin or a DB operator would).
        using (var scope = factory.Services.CreateScope())
        {
            var users = scope.ServiceProvider.GetRequiredService<UserManager<ApplicationUser>>();
            var admin = await users.FindByEmailAsync("admin@almere.test");
            Assert.NotNull(admin);
            Assert.True((await users.RemoveFromRoleAsync(admin!, PortalRoles.Admin)).Succeeded);
        }

        // The same cookie must no longer open the admin area.
        using var after = await adminClient.GetAsync("/admin/moderatie");
        Assert.Equal(HttpStatusCode.Redirect, after.StatusCode);
        Assert.Contains("/account/denied", after.Headers.Location?.ToString());
    }

    [Fact]
    public async Task Deleted_account_is_signed_out_in_every_other_session()
    {
        await using var factory = new R3PortalFactory();
        using var sessionA = factory.CreateCookieClient();
        await RegisterAsync(sessionA, "twee-sessies@almere.test", OwnerSecret);
        using var sessionB = factory.CreateCookieClient();
        await LoginAsync(sessionB, "twee-sessies@almere.test", OwnerSecret);

        using var bBefore = await sessionB.GetAsync("/portal");
        Assert.Equal(HttpStatusCode.OK, bBefore.StatusCode);

        var dash = await sessionA.GetStringAsync("/account");
        using var delete = await sessionA.PostAsync("/account/delete", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(dash),
            ["confirmPassphrase"] = OwnerSecret
        }));
        Assert.Equal(HttpStatusCode.Redirect, delete.StatusCode);

        // Session B still holds its cookie, but the account behind it is gone. /portal
        // trusts the cookie's user id, so only principal revalidation can stop it.
        using var bAfter = await sessionB.GetAsync("/portal");
        Assert.Equal(HttpStatusCode.Redirect, bAfter.StatusCode);
        Assert.Contains("/account/login", bAfter.Headers.Location?.ToString());
    }

    [Fact]
    public async Task Password_change_signs_out_other_sessions_but_keeps_current_one()
    {
        await using var factory = new R3PortalFactory();
        using var current = factory.CreateCookieClient();
        await RegisterAsync(current, "wachtwoord@almere.test", OwnerSecret);
        using var other = factory.CreateCookieClient();
        await LoginAsync(other, "wachtwoord@almere.test", OwnerSecret);

        var dash = await current.GetStringAsync("/account");
        using var change = await current.PostAsync("/account/password", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(dash),
            ["currentPassphrase"] = OwnerSecret,
            ["newPassphrase"] = OtherSecret,
            ["confirmPassphrase"] = OtherSecret
        }));
        Assert.Contains("status=pw_updated", change.Headers.Location?.ToString());

        using var currentAfter = await current.GetAsync("/account");
        Assert.Equal(HttpStatusCode.OK, currentAfter.StatusCode);
        using var otherAfter = await other.GetAsync("/account");
        Assert.Equal(HttpStatusCode.Redirect, otherAfter.StatusCode);
        Assert.Contains("/account/login", otherAfter.Headers.Location?.ToString());
    }

    private static async Task RegisterAsync(HttpClient client, string email, string secret)
    {
        var html = await client.GetStringAsync("/account/register");
        using var res = await client.PostAsync("/account/register", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(html),
            ["Email"] = email,
            ["Passphrase"] = secret,
            ["ConfirmPassphrase"] = secret
        }));
        Assert.Equal(HttpStatusCode.Redirect, res.StatusCode);
    }

    private static async Task LoginAsync(HttpClient client, string email, string secret)
    {
        var html = await client.GetStringAsync("/account/login");
        using var res = await client.PostAsync("/account/login", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractToken(html),
            ["Email"] = email,
            ["Passphrase"] = secret
        }));
        Assert.Equal(HttpStatusCode.Redirect, res.StatusCode);
    }

    private static string ExtractToken(string html)
    {
        var match = Regex.Match(html, @"name=""__RequestVerificationToken""[^>]*value=""([^""]+)""");
        Assert.True(match.Success, "Missing antiforgery token.");
        return match.Groups[1].Value;
    }

    private sealed class R3PortalFactory : WebApplicationFactory<Program>
    {
        public InMemoryBusinessPortalRepository PortalRepo { get; } = new();
        public MutableDiscoveryRepository Catalog { get; } = new();

        protected override void ConfigureWebHost(IWebHostBuilder builder)
        {
            builder.UseEnvironment("Production");
            builder.UseSetting("HTTPS_PORT", "7143");
            builder.UseSetting("IdentityFoundation:Enabled", "true");
            builder.UseSetting("AccountsPortal:Enabled", "true");
            builder.UseSetting("AccountsPortal:BootstrapLocalAdminEmail", "admin@almere.test");
            builder.UseSetting("AccountsPortal:BootstrapLocalAdminSecret", AdminSecret);
            builder.UseSetting("ConnectionStrings:HappyCityIdentity", "Host=localhost;Port=5432;Database=happyalmere;Username=happy_identity_app;SSL Mode=VerifyFull");
            builder.UseSetting("ConnectionStrings:HappyCityPortal", "Host=localhost;Port=5432;Database=happyalmere;Username=happy_portal_app;SSL Mode=VerifyFull");

            builder.ConfigureServices(services =>
            {
                services.RemoveAll<IDiscoveryRepository>();
                services.AddSingleton<IDiscoveryRepository>(Catalog);
                services.RemoveAll<ICityResolver>();
                services.AddSingleton<ICityResolver, TestCityResolver>();

                var roleStore = new R2AccountsPortalTests.InMemoryRoleStore();
                services.RemoveAll<IUserStore<ApplicationUser>>();
                services.AddSingleton<IUserStore<ApplicationUser>>(new R2AccountsPortalTests.InMemoryUserStore(roleStore));
                services.RemoveAll<IRoleStore<ApplicationRole>>();
                services.AddSingleton<IRoleStore<ApplicationRole>>(roleStore);

                services.RemoveAll<IFavoriteRepository>();
                services.AddSingleton<IFavoriteRepository>(new R2AccountsPortalTests.InMemoryFavoriteRepository());
                services.RemoveAll<IPortalAuditRepository>();
                services.AddSingleton<IPortalAuditRepository>(new R2AccountsPortalTests.InMemoryPortalAuditRepository());
                services.RemoveAll<IBusinessPortalRepository>();
                services.AddSingleton<IBusinessPortalRepository>(PortalRepo);
                services.RemoveAll<ICatalogModerationPublisher>();
                services.AddSingleton<ICatalogModerationPublisher>(Catalog);
            });
        }

        public HttpClient CreateCookieClient() => CreateClient(new WebApplicationFactoryClientOptions
        {
            BaseAddress = new Uri("https://localhost:7143"),
            AllowAutoRedirect = false,
            HandleCookies = true
        });
    }

    private sealed class MutableDiscoveryRepository : IDiscoveryRepository, ICatalogModerationPublisher
    {
        private readonly DemoDiscoveryRepository _base = new();
        private readonly ConcurrentDictionary<string, DiscoveryItem> _added = new(StringComparer.Ordinal);

        public async Task<IReadOnlyList<DiscoveryItem>> FindAsync(DiscoveryFilter filter, CancellationToken cancellationToken = default) =>
            (await _base.FindAsync(filter, cancellationToken)).Concat(_added.Values).ToArray();

        public Task<DiscoveryPage> FindPageAsync(DiscoveryFilter filter, int limit, string? cursor = null, CancellationToken cancellationToken = default) =>
            _base.FindPageAsync(filter, limit, cursor, cancellationToken);

        public async Task<DiscoveryItem?> FindBySlugAsync(string citySlug, string slug, CancellationToken cancellationToken = default) =>
            _added.TryGetValue(slug, out var item) ? item : await _base.FindBySlugAsync(citySlug, slug, cancellationToken);

        public Task<IReadOnlyList<string>> FindDistrictsAsync(string citySlug, CancellationToken cancellationToken = default) =>
            _base.FindDistrictsAsync(citySlug, cancellationToken);

        public Task<string> PublishApprovedSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default)
        {
            var slug = PortalSubmissionValidation.ToSafeSlug(submission.Title);
            var desc = string.IsNullOrWhiteSpace(submission.OfficialDomain)
                ? submission.Description
                : $"{submission.Description.TrimEnd('.')}. Bron: {submission.OfficialDomain}.";
            _added[slug] = new DiscoveryItem(submission.Title, desc, submission.Category, submission.District, "♨", slug);
            return Task.FromResult(slug);
        }
    }

    private sealed class InMemoryBusinessPortalRepository : IBusinessPortalRepository
    {
        private readonly ConcurrentDictionary<Guid, BusinessSubmission> _submissions = new();
        private readonly ConcurrentDictionary<Guid, BusinessClaim> _claims = new();

        public IReadOnlyList<BusinessSubmission> AllSubmissions() => _submissions.Values.ToArray();
        public IReadOnlyList<BusinessClaim> AllClaims() => _claims.Values.ToArray();

        public Task<BusinessSubmission> CreateSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default)
        {
            _submissions[submission.Id] = submission;
            return Task.FromResult(submission);
        }

        public Task<IReadOnlyList<BusinessSubmission>> GetSubmissionsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<BusinessSubmission>>(_submissions.Values
                .Where(x => x.SubmittedByUserId == userId && x.CitySlug == citySlug)
                .OrderByDescending(x => x.CreatedUtc).ToArray());

        public Task<IReadOnlyList<BusinessSubmission>> GetPendingSubmissionsAsync(string citySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<BusinessSubmission>>(_submissions.Values
                .Where(x => x.CitySlug == citySlug && x.Status == PortalStatuses.Pending)
                .OrderBy(x => x.CreatedUtc).ToArray());

        public Task<BusinessSubmission?> FindSubmissionAsync(Guid id, CancellationToken cancellationToken = default) =>
            Task.FromResult(_submissions.TryGetValue(id, out var sub) ? sub : null);

        public Task<bool> WithdrawSubmissionAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default)
        {
            if (!_submissions.TryGetValue(id, out var sub) || sub.SubmittedByUserId != ownerUserId || sub.Status != PortalStatuses.Pending)
                return Task.FromResult(false);
            sub.Status = PortalStatuses.Withdrawn;
            return Task.FromResult(true);
        }

        public Task<BusinessSubmission?> ModerateSubmissionAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, string? publishedSlug, CancellationToken cancellationToken = default)
        {
            if (!_submissions.TryGetValue(id, out var sub) || sub.Status != PortalStatuses.Pending)
                return Task.FromResult<BusinessSubmission?>(null);
            sub.Status = newStatus;
            sub.ModeratedByUserId = moderatorUserId;
            sub.ModeratorNote = moderatorNote;
            sub.PublishedSlug = publishedSlug;
            return Task.FromResult<BusinessSubmission?>(sub);
        }

        public Task<BusinessClaim> CreateClaimAsync(BusinessClaim claim, CancellationToken cancellationToken = default)
        {
            _claims[claim.Id] = claim;
            return Task.FromResult(claim);
        }

        public Task<IReadOnlyList<BusinessClaim>> GetClaimsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<BusinessClaim>>(_claims.Values
                .Where(x => x.ClaimedByUserId == userId && x.CitySlug == citySlug)
                .OrderByDescending(x => x.CreatedUtc).ToArray());

        public Task<IReadOnlyList<BusinessClaim>> GetPendingClaimsAsync(string citySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<BusinessClaim>>(_claims.Values
                .Where(x => x.CitySlug == citySlug && x.Status == PortalStatuses.Pending)
                .OrderBy(x => x.CreatedUtc).ToArray());

        public Task<bool> WithdrawClaimAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default)
        {
            if (!_claims.TryGetValue(id, out var claim) || claim.ClaimedByUserId != ownerUserId || claim.Status != PortalStatuses.Pending)
                return Task.FromResult(false);
            claim.Status = PortalStatuses.Withdrawn;
            return Task.FromResult(true);
        }

        public Task<BusinessClaim?> ModerateClaimAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, CancellationToken cancellationToken = default)
        {
            if (!_claims.TryGetValue(id, out var claim) || claim.Status != PortalStatuses.Pending)
                return Task.FromResult<BusinessClaim?>(null);
            claim.Status = newStatus;
            claim.ModeratedByUserId = moderatorUserId;
            claim.ModeratorNote = moderatorNote;
            return Task.FromResult<BusinessClaim?>(claim);
        }
    }
}
