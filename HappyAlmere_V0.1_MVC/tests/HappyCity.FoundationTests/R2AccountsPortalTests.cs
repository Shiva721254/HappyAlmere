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

public sealed class R2AccountsPortalTests
{
    private const string ValidTestSecret = "AlmereTest2026Secure";
    private const string UpdatedTestSecret = "AlmereUpdated2026Safe";
    private const string WrongTestSecret = "WrongSecret2026Fail";

    [Theory]
    [InlineData("/account/login")]
    [InlineData("/account/register")]
    [InlineData("/account")]
    [InlineData("/account/denied")]
    public async Task Portal_routes_return_404_without_cookies_when_disabled(string path)
    {
        await using var factory = new FoundationFactory();
        using var client = factory.HttpsClient();
        using var response = await client.GetAsync(path);
        Assert.Equal(HttpStatusCode.NotFound, response.StatusCode);
        Assert.False(response.Headers.TryGetValues("Set-Cookie", out _));
        Assert.Contains("script-src 'none'", response.Headers.GetValues("Content-Security-Policy").Single());
    }

    [Fact]
    public void Portal_configuration_enforces_happy_portal_app_and_verified_tls()
    {
        Assert.Throws<InvalidOperationException>(() => PortalConfiguration.RequireRuntimeConnection("Host=localhost;Username=happy_portal_app;SSL Mode=Disable"));
        Assert.Throws<InvalidOperationException>(() => PortalConfiguration.RequireRuntimeConnection("Host=localhost;Username=happy_app;SSL Mode=VerifyFull"));
        var valid = PortalConfiguration.RequireRuntimeConnection("Host=localhost;Database=happyalmere;Username=happy_portal_app;SSL Mode=VerifyFull");
        Assert.Contains("happy_portal_app", valid);
    }

    [Fact]
    public void Portal_persistence_fails_closed_if_identity_disabled()
    {
        var config = new ConfigurationBuilder().AddInMemoryCollection(new Dictionary<string, string?>
        {
            ["AccountsPortal:Enabled"] = "true",
            ["IdentityFoundation:Enabled"] = "false"
        }).Build();

        Assert.Throws<InvalidOperationException>(() => new ServiceCollection().AddPortalPersistence(config));
    }

    [Fact]
    public async Task Full_account_lifecycle_register_favorites_passphrase_change_and_gdpr_delete()
    {
        await using var factory = new PortalEnabledFactory();
        using var client = factory.CreateCookieClient();

        // 1. Register page renders with CSRF token and security headers
        using var regPage = await client.GetAsync("/account/register");
        Assert.Equal(HttpStatusCode.OK, regPage.StatusCode);
        var regHtml = await regPage.Content.ReadAsStringAsync();
        Assert.Contains("Account aanmaken", regHtml);
        var regToken = ExtractAntiForgeryToken(regHtml);

        // 2. Register with strong passphrase and verify __Host- cookie + redirect to /account
        using var regPost = await client.PostAsync("/account/register", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = regToken,
            ["Email"] = "inwoner@almere.test",
            ["Passphrase"] = ValidTestSecret,
            ["ConfirmPassphrase"] = ValidTestSecret
        }));
        Assert.Equal(HttpStatusCode.Redirect, regPost.StatusCode);
        Assert.Equal("/account", regPost.Headers.Location?.ToString());
        var setCookies = regPost.Headers.GetValues("Set-Cookie").ToArray();
        Assert.Contains(setCookies, c => c.Contains("__Host-HappyAlmere.Auth") && c.Contains("httponly", StringComparison.OrdinalIgnoreCase) && c.Contains("secure", StringComparison.OrdinalIgnoreCase));

        // 3. Account dashboard shows email and empty favorites
        using var dash1 = await client.GetAsync("/account");
        Assert.Equal(HttpStatusCode.OK, dash1.StatusCode);
        var dash1Html = await dash1.Content.ReadAsStringAsync();
        Assert.Contains("inwoner@almere.test", dash1Html);
        Assert.Contains("0 favorieten", dash1Html);

        // 4. Detail page shows favorite button; toggle favorite saves entry
        var detailHtml = await client.GetStringAsync("/ontdek/wandeling");
        Assert.Contains("Bewaar als favoriet", detailHtml);
        var favToken = ExtractAntiForgeryToken(detailHtml);
        using var favPost = await client.PostAsync("/account/favorites/wandeling", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = favToken,
            ["returnUrl"] = "/ontdek/wandeling"
        }));
        Assert.Equal(HttpStatusCode.Redirect, favPost.StatusCode);
        Assert.Equal("/ontdek/wandeling", favPost.Headers.Location?.ToString());

        var detailSavedHtml = await client.GetStringAsync("/ontdek/wandeling");
        Assert.Contains("Bewaard in favorieten", detailSavedHtml);

        var dash2Html = await client.GetStringAsync("/account");
        Assert.Contains("1 favoriet", dash2Html);
        Assert.Contains("Een wandeling aan het water", dash2Html);

        // 5. Change passphrase succeeds
        var pwToken = ExtractAntiForgeryToken(dash2Html);
        using var pwPost = await client.PostAsync("/account/password", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = pwToken,
            ["currentPassphrase"] = ValidTestSecret,
            ["newPassphrase"] = UpdatedTestSecret,
            ["confirmPassphrase"] = UpdatedTestSecret
        }));
        Assert.Equal(HttpStatusCode.Redirect, pwPost.StatusCode);
        Assert.Contains("status=pw_updated", pwPost.Headers.Location?.ToString());

        // 6. GDPR self-service account deletion removes user + favorites
        var dash3Html = await client.GetStringAsync("/account");
        var delToken = ExtractAntiForgeryToken(dash3Html);
        using var delPost = await client.PostAsync("/account/delete", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = delToken,
            ["confirmPassphrase"] = UpdatedTestSecret
        }));
        Assert.Equal(HttpStatusCode.Redirect, delPost.StatusCode);
        Assert.Equal("/", delPost.Headers.Location?.ToString());
        Assert.Empty(factory.Favorites.All());

        // 7. Signed-out /account redirects to login
        using var afterDelete = await client.GetAsync("/account");
        Assert.Equal(HttpStatusCode.Redirect, afterDelete.StatusCode);
        Assert.Contains("/account/login", afterDelete.Headers.Location?.ToString());
    }

    [Fact]
    public async Task Login_blocks_open_redirect_enforces_lockout_and_requires_csrf()
    {
        await using var factory = new PortalEnabledFactory();
        using var client = factory.CreateCookieClient();

        // Missing CSRF token rejected with 400
        using var noCsrf = await client.PostAsync("/account/login", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["Email"] = "test@almere.test",
            ["Passphrase"] = ValidTestSecret
        }));
        Assert.Equal(HttpStatusCode.BadRequest, noCsrf.StatusCode);

        // Register user then log out
        var regHtml = await client.GetStringAsync("/account/register");
        using var reg = await client.PostAsync("/account/register", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractAntiForgeryToken(regHtml),
            ["Email"] = "lockout@almere.test",
            ["Passphrase"] = ValidTestSecret,
            ["ConfirmPassphrase"] = ValidTestSecret
        }));
        Assert.Equal(HttpStatusCode.Redirect, reg.StatusCode);

        var dashHtml = await client.GetStringAsync("/account");
        using var logout = await client.PostAsync("/account/logout", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractAntiForgeryToken(dashHtml)
        }));
        Assert.Equal(HttpStatusCode.Redirect, logout.StatusCode);

        // Open redirect in returnUrl is stripped to safe local /account
        var loginHtml = await client.GetStringAsync("/account/login?returnUrl=https%3A%2F%2Fevil.example");
        using var okLogin = await client.PostAsync("/account/login", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractAntiForgeryToken(loginHtml),
            ["Email"] = "lockout@almere.test",
            ["Passphrase"] = ValidTestSecret,
            ["ReturnUrl"] = "https://evil.example"
        }));
        Assert.Equal(HttpStatusCode.Redirect, okLogin.StatusCode);
        Assert.Equal("/account", okLogin.Headers.Location?.ToString());

        // Logout again and trigger 5 failed attempts -> lockout message
        var dash2 = await client.GetStringAsync("/account");
        await client.PostAsync("/account/logout", new FormUrlEncodedContent(new Dictionary<string, string>
        {
            ["__RequestVerificationToken"] = ExtractAntiForgeryToken(dash2)
        }));

        string lastBody = string.Empty;
        for (var i = 0; i < 5; i++)
        {
            var page = await client.GetStringAsync("/account/login");
            using var attempt = await client.PostAsync("/account/login", new FormUrlEncodedContent(new Dictionary<string, string>
            {
                ["__RequestVerificationToken"] = ExtractAntiForgeryToken(page),
                ["Email"] = "lockout@almere.test",
                ["Passphrase"] = WrongTestSecret
            }));
            lastBody = await attempt.Content.ReadAsStringAsync();
        }

        Assert.Contains("tijdelijk geblokkeerd", lastBody);
    }

    private static string ExtractAntiForgeryToken(string html)
    {
        var match = Regex.Match(html, @"name=""__RequestVerificationToken""[^>]*value=""([^""]+)""");
        Assert.True(match.Success, "Missing antiforgery token in form HTML.");
        return match.Groups[1].Value;
    }

    internal sealed class PortalEnabledFactory : WebApplicationFactory<Program>
    {
        public InMemoryFavoriteRepository Favorites { get; } = new();
        public InMemoryPortalAuditRepository Audit { get; } = new();
        public InMemoryUserStore Users { get; } = new();

        protected override void ConfigureWebHost(IWebHostBuilder builder)
        {
            builder.UseEnvironment("Production");
            builder.UseSetting("HTTPS_PORT", "7143");
            builder.UseSetting("IdentityFoundation:Enabled", "true");
            builder.UseSetting("AccountsPortal:Enabled", "true");
            builder.UseSetting("ConnectionStrings:HappyCityIdentity", "Host=localhost;Port=5432;Database=happyalmere;Username=happy_identity_app;SSL Mode=VerifyFull");
            builder.UseSetting("ConnectionStrings:HappyCityPortal", "Host=localhost;Port=5432;Database=happyalmere;Username=happy_portal_app;SSL Mode=VerifyFull");
            builder.ConfigureAppConfiguration((_, config) => config.AddInMemoryCollection(new Dictionary<string, string?>
            {
                ["HTTPS_PORT"] = "7143",
                ["IdentityFoundation:Enabled"] = "true",
                ["AccountsPortal:Enabled"] = "true",
                ["ConnectionStrings:HappyCityIdentity"] = "Host=localhost;Port=5432;Database=happyalmere;Username=happy_identity_app;SSL Mode=VerifyFull",
                ["ConnectionStrings:HappyCityPortal"] = "Host=localhost;Port=5432;Database=happyalmere;Username=happy_portal_app;SSL Mode=VerifyFull"
            }));

            builder.ConfigureServices(services =>
            {
                services.RemoveAll<IDiscoveryRepository>();
                services.AddSingleton<IDiscoveryRepository, DemoDiscoveryRepository>();
                services.RemoveAll<ICityResolver>();
                services.AddSingleton<ICityResolver, TestCityResolver>();

                services.RemoveAll<IUserStore<ApplicationUser>>();
                services.AddSingleton<IUserStore<ApplicationUser>>(Users);
                services.RemoveAll<IRoleStore<ApplicationRole>>();
                services.AddSingleton<IRoleStore<ApplicationRole>>(new InMemoryRoleStore());

                services.RemoveAll<IFavoriteRepository>();
                services.AddSingleton<IFavoriteRepository>(Favorites);
                services.RemoveAll<IPortalAuditRepository>();
                services.AddSingleton<IPortalAuditRepository>(Audit);
            });
        }

        public HttpClient CreateCookieClient() => CreateClient(new WebApplicationFactoryClientOptions
        {
            BaseAddress = new Uri("https://localhost:7143"),
            AllowAutoRedirect = false,
            HandleCookies = true
        });
    }

    internal sealed class InMemoryFavoriteRepository : IFavoriteRepository
    {
        private readonly ConcurrentDictionary<(Guid UserId, string City, string Slug), DateTimeOffset> _items = new();

        public IReadOnlyCollection<(Guid UserId, string City, string Slug)> All() => _items.Keys.ToArray();

        public Task<IReadOnlyList<string>> GetSlugsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<string>>(_items
                .Where(x => x.Key.UserId == userId && x.Key.City == citySlug)
                .OrderByDescending(x => x.Value)
                .Select(x => x.Key.Slug)
                .ToArray());

        public Task<bool> IsFavoriteAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default) =>
            Task.FromResult(_items.ContainsKey((userId, citySlug, entrySlug)));

        public Task<bool> ToggleAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default)
        {
            var key = (userId, citySlug, entrySlug);
            if (_items.TryRemove(key, out _))
                return Task.FromResult(false);

            _items[key] = DateTimeOffset.UtcNow;
            return Task.FromResult(true);
        }

        public Task DeleteAllForUserAsync(Guid userId, CancellationToken cancellationToken = default)
        {
            foreach (var key in _items.Keys.Where(k => k.UserId == userId).ToArray())
                _items.TryRemove(key, out _);
            return Task.CompletedTask;
        }
    }

    internal sealed class InMemoryPortalAuditRepository : IPortalAuditRepository
    {
        private readonly ConcurrentQueue<PortalAuditEvent> _events = new();

        public Task RecordAsync(Guid? actorUserId, string action, string targetType, string targetId, string summary, CancellationToken cancellationToken = default)
        {
            _events.Enqueue(new PortalAuditEvent
            {
                Id = Guid.NewGuid(),
                ActorUserId = actorUserId,
                Action = action,
                TargetType = targetType,
                TargetId = targetId,
                Summary = summary,
                CreatedUtc = DateTimeOffset.UtcNow
            });
            return Task.CompletedTask;
        }

        public Task<IReadOnlyList<PortalAuditEvent>> GetRecentAsync(int limit = 50, CancellationToken cancellationToken = default) =>
            Task.FromResult<IReadOnlyList<PortalAuditEvent>>(_events.Reverse().Take(limit).ToArray());
    }

    internal sealed class InMemoryRoleStore : IRoleStore<ApplicationRole>
    {
        private readonly ConcurrentDictionary<Guid, ApplicationRole> _roles = new();
        public string ResolveDisplayName(string normalizedOrName) =>
            _roles.Values.FirstOrDefault(r => string.Equals(r.NormalizedName, normalizedOrName, StringComparison.OrdinalIgnoreCase)
                || string.Equals(r.Name, normalizedOrName, StringComparison.OrdinalIgnoreCase))?.Name ?? normalizedOrName;
        public void Dispose() { }
        public Task<IdentityResult> CreateAsync(ApplicationRole role, CancellationToken cancellationToken) { _roles[role.Id] = role; return Task.FromResult(IdentityResult.Success); }
        public Task<IdentityResult> UpdateAsync(ApplicationRole role, CancellationToken cancellationToken) { _roles[role.Id] = role; return Task.FromResult(IdentityResult.Success); }
        public Task<IdentityResult> DeleteAsync(ApplicationRole role, CancellationToken cancellationToken) { _roles.TryRemove(role.Id, out _); return Task.FromResult(IdentityResult.Success); }
        public Task<string> GetRoleIdAsync(ApplicationRole role, CancellationToken cancellationToken) => Task.FromResult(role.Id.ToString("D"));
        public Task<string?> GetRoleNameAsync(ApplicationRole role, CancellationToken cancellationToken) => Task.FromResult(role.Name);
        public Task SetRoleNameAsync(ApplicationRole role, string? roleName, CancellationToken cancellationToken) { role.Name = roleName; return Task.CompletedTask; }
        public Task<string?> GetNormalizedRoleNameAsync(ApplicationRole role, CancellationToken cancellationToken) => Task.FromResult(role.NormalizedName);
        public Task SetNormalizedRoleNameAsync(ApplicationRole role, string? normalizedName, CancellationToken cancellationToken) { role.NormalizedName = normalizedName; return Task.CompletedTask; }
        public Task<ApplicationRole?> FindByIdAsync(string roleId, CancellationToken cancellationToken) => Task.FromResult(Guid.TryParse(roleId, out var id) && _roles.TryGetValue(id, out var r) ? r : null);
        public Task<ApplicationRole?> FindByNameAsync(string normalizedRoleName, CancellationToken cancellationToken) => Task.FromResult(_roles.Values.FirstOrDefault(r => r.NormalizedName == normalizedRoleName));
    }

    internal sealed class InMemoryUserStore(InMemoryRoleStore? roleStore = null) :
        IUserPasswordStore<ApplicationUser>,
        IUserEmailStore<ApplicationUser>,
        IUserLockoutStore<ApplicationUser>,
        IUserSecurityStampStore<ApplicationUser>,
        IUserRoleStore<ApplicationUser>
    {
        private readonly ConcurrentDictionary<Guid, ApplicationUser> _users = new();
        private readonly ConcurrentDictionary<Guid, HashSet<string>> _userRoles = new();

        public void Dispose() { }
        public Task<string> GetUserIdAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.Id.ToString("D"));
        public Task<string?> GetUserNameAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.UserName);
        public Task SetUserNameAsync(ApplicationUser user, string? userName, CancellationToken cancellationToken) { user.UserName = userName; return Task.CompletedTask; }
        public Task<string?> GetNormalizedUserNameAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.NormalizedUserName);
        public Task SetNormalizedUserNameAsync(ApplicationUser user, string? normalizedName, CancellationToken cancellationToken) { user.NormalizedUserName = normalizedName; return Task.CompletedTask; }
        public Task<IdentityResult> CreateAsync(ApplicationUser user, CancellationToken cancellationToken) { _users[user.Id] = user; return Task.FromResult(IdentityResult.Success); }
        public Task<IdentityResult> UpdateAsync(ApplicationUser user, CancellationToken cancellationToken) { _users[user.Id] = user; return Task.FromResult(IdentityResult.Success); }
        public Task<IdentityResult> DeleteAsync(ApplicationUser user, CancellationToken cancellationToken) { _users.TryRemove(user.Id, out _); _userRoles.TryRemove(user.Id, out _); return Task.FromResult(IdentityResult.Success); }
        public Task<ApplicationUser?> FindByIdAsync(string userId, CancellationToken cancellationToken) => Task.FromResult(Guid.TryParse(userId, out var id) && _users.TryGetValue(id, out var u) ? u : null);
        public Task<ApplicationUser?> FindByNameAsync(string normalizedUserName, CancellationToken cancellationToken) => Task.FromResult(_users.Values.FirstOrDefault(u => u.NormalizedUserName == normalizedUserName));
        public Task SetPasswordHashAsync(ApplicationUser user, string? passwordHash, CancellationToken cancellationToken) { user.PasswordHash = passwordHash; return Task.CompletedTask; }
        public Task<string?> GetPasswordHashAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.PasswordHash);
        public Task<bool> HasPasswordAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(!string.IsNullOrEmpty(user.PasswordHash));
        public Task SetEmailAsync(ApplicationUser user, string? email, CancellationToken cancellationToken) { user.Email = email; return Task.CompletedTask; }
        public Task<string?> GetEmailAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.Email);
        public Task<bool> GetEmailConfirmedAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.EmailConfirmed);
        public Task SetEmailConfirmedAsync(ApplicationUser user, bool confirmed, CancellationToken cancellationToken) { user.EmailConfirmed = confirmed; return Task.CompletedTask; }
        public Task<ApplicationUser?> FindByEmailAsync(string normalizedEmail, CancellationToken cancellationToken) => Task.FromResult(_users.Values.FirstOrDefault(u => u.NormalizedEmail == normalizedEmail));
        public Task<string?> GetNormalizedEmailAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.NormalizedEmail);
        public Task SetNormalizedEmailAsync(ApplicationUser user, string? normalizedEmail, CancellationToken cancellationToken) { user.NormalizedEmail = normalizedEmail; return Task.CompletedTask; }
        public Task<DateTimeOffset?> GetLockoutEndDateAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.LockoutEnd);
        public Task SetLockoutEndDateAsync(ApplicationUser user, DateTimeOffset? lockoutEnd, CancellationToken cancellationToken) { user.LockoutEnd = lockoutEnd; return Task.CompletedTask; }
        public Task<int> IncrementAccessFailedCountAsync(ApplicationUser user, CancellationToken cancellationToken) { user.AccessFailedCount++; return Task.FromResult(user.AccessFailedCount); }
        public Task ResetAccessFailedCountAsync(ApplicationUser user, CancellationToken cancellationToken) { user.AccessFailedCount = 0; return Task.CompletedTask; }
        public Task<int> GetAccessFailedCountAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.AccessFailedCount);
        public Task<bool> GetLockoutEnabledAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.LockoutEnabled);
        public Task SetLockoutEnabledAsync(ApplicationUser user, bool enabled, CancellationToken cancellationToken) { user.LockoutEnabled = enabled; return Task.CompletedTask; }
        public Task SetSecurityStampAsync(ApplicationUser user, string stamp, CancellationToken cancellationToken) { user.SecurityStamp = stamp; return Task.CompletedTask; }
        public Task<string?> GetSecurityStampAsync(ApplicationUser user, CancellationToken cancellationToken) => Task.FromResult(user.SecurityStamp);
        public Task AddToRoleAsync(ApplicationUser user, string roleName, CancellationToken cancellationToken) { _userRoles.GetOrAdd(user.Id, _ => new HashSet<string>(StringComparer.OrdinalIgnoreCase)).Add(roleName); return Task.CompletedTask; }
        public Task RemoveFromRoleAsync(ApplicationUser user, string roleName, CancellationToken cancellationToken) { if (_userRoles.TryGetValue(user.Id, out var set)) set.Remove(roleName); return Task.CompletedTask; }
        public Task<IList<string>> GetRolesAsync(ApplicationUser user, CancellationToken cancellationToken) =>
            Task.FromResult<IList<string>>(_userRoles.TryGetValue(user.Id, out var set)
                ? set.Select(r => roleStore?.ResolveDisplayName(r) ?? r).ToList()
                : new List<string>());
        public Task<bool> IsInRoleAsync(ApplicationUser user, string roleName, CancellationToken cancellationToken) => Task.FromResult(_userRoles.TryGetValue(user.Id, out var set) && set.Contains(roleName));
        public Task<IList<ApplicationUser>> GetUsersInRoleAsync(string roleName, CancellationToken cancellationToken) => Task.FromResult<IList<ApplicationUser>>(_users.Values.Where(u => _userRoles.TryGetValue(u.Id, out var set) && set.Contains(roleName)).ToList());
    }
}
