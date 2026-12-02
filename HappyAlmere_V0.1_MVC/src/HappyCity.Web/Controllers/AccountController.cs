using System.Security.Claims;
using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Domain;
using HappyCity.Infrastructure.Identity;
using HappyCity.Web.CityContext;
using HappyCity.Web.Portal;
using HappyCity.Web.ViewModels;
using Microsoft.AspNetCore.Identity;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.RateLimiting;

namespace HappyCity.Web.Controllers;

[PortalEnabled]
public sealed class AccountController(
    IServiceProvider services,
    IDiscoveryService discovery,
    ICityContext city) : Controller
{
    private UserManager<ApplicationUser> Users => services.GetRequiredService<UserManager<ApplicationUser>>();
    private SignInManager<ApplicationUser> SignIns => services.GetRequiredService<SignInManager<ApplicationUser>>();
    private IFavoriteRepository Favorites => services.GetRequiredService<IFavoriteRepository>();
    private IPortalAuditRepository Audit => services.GetRequiredService<IPortalAuditRepository>();

    [HttpGet("/account/register")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult Register(string? returnUrl = null)
    {
        if (User.Identity?.IsAuthenticated == true)
            return RedirectToSafeLocal(returnUrl);

        return View(new RegisterFormModel { ReturnUrl = SafeReturnUrl(returnUrl) });
    }

    [HttpPost("/account/register")]
    [EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> RegisterPost(RegisterFormModel model, CancellationToken cancellationToken)
    {
        model.ReturnUrl = SafeReturnUrl(model.ReturnUrl);
        model.Email = (model.Email ?? string.Empty).Trim();

        var emailError = AccountValidation.ValidateEmail(model.Email);
        if (emailError is not null)
        {
            model.ErrorMessage = emailError;
            model.Passphrase = string.Empty;
            model.ConfirmPassphrase = string.Empty;
            return View("Register", model);
        }

        var passphraseError = AccountValidation.ValidatePassphrase(model.Passphrase);
        if (passphraseError is not null)
        {
            model.ErrorMessage = passphraseError;
            model.Passphrase = string.Empty;
            model.ConfirmPassphrase = string.Empty;
            return View("Register", model);
        }

        if (!string.Equals(model.Passphrase, model.ConfirmPassphrase, StringComparison.Ordinal))
        {
            model.ErrorMessage = "De twee wachtwoorden komen niet overeen.";
            model.Passphrase = string.Empty;
            model.ConfirmPassphrase = string.Empty;
            return View("Register", model);
        }

        var existing = await Users.FindByEmailAsync(model.Email);
        if (existing is not null)
        {
            model.ErrorMessage = "Registratie kon niet worden voltooid. Controleer je gegevens of probeer in te loggen.";
            model.Passphrase = string.Empty;
            model.ConfirmPassphrase = string.Empty;
            return View("Register", model);
        }

        var userId = Guid.NewGuid();
        var user = new ApplicationUser
        {
            Id = userId,
            UserName = userId.ToString("N"),
            Email = model.Email,
            EmailConfirmed = false,
            LockoutEnabled = true
        };

        var createResult = await Users.CreateAsync(user, model.Passphrase);
        if (!createResult.Succeeded)
        {
            model.ErrorMessage = "Registratie kon niet worden voltooid. Kies een sterker wachtwoord.";
            model.Passphrase = string.Empty;
            model.ConfirmPassphrase = string.Empty;
            return View("Register", model);
        }

        await SignIns.SignInAsync(user, isPersistent: false);
        await Audit.RecordAsync(user.Id, "account.registered", "user", user.Id.ToString("D"), "New local account registered.", cancellationToken);
        return RedirectToSafeLocal(model.ReturnUrl);
    }

    [HttpGet("/account/login")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult Login(string? returnUrl = null)
    {
        if (User.Identity?.IsAuthenticated == true)
            return RedirectToSafeLocal(returnUrl);

        return View(new LoginFormModel { ReturnUrl = SafeReturnUrl(returnUrl) });
    }

    [HttpPost("/account/login")]
    [EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> LoginPost(LoginFormModel model, CancellationToken cancellationToken)
    {
        model.ReturnUrl = SafeReturnUrl(model.ReturnUrl);
        model.Email = (model.Email ?? string.Empty).Trim();

        if (string.IsNullOrWhiteSpace(model.Email) || string.IsNullOrEmpty(model.Passphrase) || AccountValidation.ContainsUnsafeChars(model.Email))
        {
            model.ErrorMessage = "Onjuist e-mailadres of wachtwoord.";
            model.Passphrase = string.Empty;
            return View("Login", model);
        }

        var user = await Users.FindByEmailAsync(model.Email);
        if (user is null)
        {
            model.ErrorMessage = "Onjuist e-mailadres of wachtwoord.";
            model.Passphrase = string.Empty;
            return View("Login", model);
        }

        var result = await SignIns.PasswordSignInAsync(user, model.Passphrase, isPersistent: false, lockoutOnFailure: true);
        if (result.IsLockedOut)
        {
            await Audit.RecordAsync(user.Id, "account.lockout", "user", user.Id.ToString("D"), "Account temporarily locked after failed login attempts.", cancellationToken);
            model.ErrorMessage = "Dit account is tijdelijk geblokkeerd na te veel mislukte inlogpogingen. Probeer het over 15 minuten opnieuw.";
            model.Passphrase = string.Empty;
            return View("Login", model);
        }

        if (!result.Succeeded)
        {
            model.ErrorMessage = "Onjuist e-mailadres of wachtwoord.";
            model.Passphrase = string.Empty;
            return View("Login", model);
        }

        await Audit.RecordAsync(user.Id, "account.login", "user", user.Id.ToString("D"), "User signed in.", cancellationToken);
        return RedirectToSafeLocal(model.ReturnUrl);
    }

    [HttpPost("/account/logout")]
    [PortalAuthorize]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> Logout(CancellationToken cancellationToken)
    {
        var userId = GetCurrentUserId();
        await SignIns.SignOutAsync();
        if (userId is not null)
            await Audit.RecordAsync(userId, "account.logout", "user", userId.Value.ToString("D"), "User signed out.", cancellationToken);

        return RedirectToAction("Index", "Home");
    }

    [HttpGet("/account")]
    [PortalAuthorize, CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> Index(string? status = null, string? error = null, CancellationToken cancellationToken = default)
    {
        var user = await Users.GetUserAsync(User);
        if (user is null)
        {
            await SignIns.SignOutAsync();
            return RedirectToAction(nameof(Login));
        }

        var favoriteItems = await LoadUserFavoritesAsync(user.Id, city.CitySlug, cancellationToken);
        var model = new AccountDashboardViewModel
        {
            Email = user.Email ?? string.Empty,
            IsAdmin = User.IsInRole(PortalRoles.Admin),
            Favorites = favoriteItems,
            StatusMessage = MapStatusCode(status),
            ErrorMessage = MapErrorCode(error)
        };
        return View(model);
    }

    [HttpPost("/account/password")]
    [PortalAuthorize, EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> ChangePassword(string currentPassphrase, string newPassphrase, string confirmPassphrase, CancellationToken cancellationToken)
    {
        var user = await Users.GetUserAsync(User);
        if (user is null)
            return RedirectToAction(nameof(Login));

        var err = AccountValidation.ValidatePassphrase(newPassphrase);
        if (err is not null)
            return RedirectToAction(nameof(Index), new { error = "weak" });

        if (!string.Equals(newPassphrase, confirmPassphrase, StringComparison.Ordinal))
            return RedirectToAction(nameof(Index), new { error = "mismatch" });

        var result = await Users.ChangePasswordAsync(user, currentPassphrase ?? string.Empty, newPassphrase);
        if (!result.Succeeded)
            return RedirectToAction(nameof(Index), new { error = "current" });

        await SignIns.RefreshSignInAsync(user);
        await Audit.RecordAsync(user.Id, "account.password_changed", "user", user.Id.ToString("D"), "User updated passphrase.", cancellationToken);
        return RedirectToAction(nameof(Index), new { status = "pw_updated" });
    }

    [HttpPost("/account/delete")]
    [PortalAuthorize, EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> DeleteAccount(string confirmPassphrase, CancellationToken cancellationToken)
    {
        var user = await Users.GetUserAsync(User);
        if (user is null)
            return RedirectToAction(nameof(Login));

        var valid = await Users.CheckPasswordAsync(user, confirmPassphrase ?? string.Empty);
        if (!valid)
            return RedirectToAction(nameof(Index), new { error = "delete_auth" });

        var userId = user.Id;
        await Favorites.DeleteAllForUserAsync(userId, cancellationToken);
        await Audit.RecordAsync(null, "account.deleted", "user", userId.ToString("D"), "User executed AVG/GDPR self-service account deletion.", cancellationToken);
        await Users.DeleteAsync(user);
        await SignIns.SignOutAsync();
        return RedirectToAction("Index", "Home");
    }

    [HttpPost("/account/favorites/{slug}")]
    [PortalAuthorize, CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> ToggleFavorite(string slug, string? returnUrl = null, CancellationToken cancellationToken = default)
    {
        if (!DiscoveryFilter.IsValidSlug(slug))
            return NotFound();

        var item = await discovery.FindBySlugAsync(city.CitySlug, slug, cancellationToken);
        if (item is null)
            return NotFound();

        var userId = GetCurrentUserId();
        if (userId is null)
            return Challenge();

        var saved = await Favorites.ToggleAsync(userId.Value, city.CitySlug, slug, cancellationToken);
        await Audit.RecordAsync(userId, saved ? "favorite.added" : "favorite.removed", "entry", slug, $"Favorite {(saved ? "added" : "removed")} in {city.CitySlug}.", cancellationToken);

        var safe = SafeReturnUrl(returnUrl);
        if (safe is not null)
            return LocalRedirect(safe);

        return RedirectToAction("Detail", "Home", new { slug });
    }

    [HttpGet("/account/denied")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult AccessDenied()
    {
        Response.StatusCode = StatusCodes.Status403Forbidden;
        return View();
    }

    private async Task<IReadOnlyList<DiscoveryItem>> LoadUserFavoritesAsync(Guid userId, string citySlug, CancellationToken cancellationToken)
    {
        var slugs = await Favorites.GetSlugsForUserAsync(userId, citySlug, cancellationToken);
        if (slugs.Count == 0)
            return Array.Empty<DiscoveryItem>();

        var resolved = new List<DiscoveryItem>(slugs.Count);
        foreach (var slug in slugs)
        {
            var item = await discovery.FindBySlugAsync(citySlug, slug, cancellationToken);
            if (item is not null)
                resolved.Add(item);
        }

        return resolved;
    }

    private Guid? GetCurrentUserId()
    {
        var raw = User.FindFirstValue(ClaimTypes.NameIdentifier);
        return Guid.TryParse(raw, out var id) ? id : null;
    }

    private string? SafeReturnUrl(string? returnUrl) =>
        !string.IsNullOrWhiteSpace(returnUrl) && Url.IsLocalUrl(returnUrl) ? returnUrl : null;

    private IActionResult RedirectToSafeLocal(string? returnUrl)
    {
        var safe = SafeReturnUrl(returnUrl);
        return safe is not null ? LocalRedirect(safe) : RedirectToAction(nameof(Index));
    }

    private static string? MapStatusCode(string? code) => code switch
    {
        "pw_updated" => "Je wachtwoord is succesvol gewijzigd.",
        _ => null
    };

    private static string? MapErrorCode(string? code) => code switch
    {
        "weak" => "Kies een nieuw wachtwoord van minimaal 12 tekens met hoofdletter, kleine letter en cijfer.",
        "mismatch" => "De nieuwe wachtwoorden komen niet overeen.",
        "current" => "Je huidige wachtwoord klopt niet.",
        "delete_auth" => "Bevestig met je juiste wachtwoord om je account te verwijderen.",
        _ => null
    };
}
