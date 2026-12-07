using HappyCity.Infrastructure.Identity;
using Microsoft.AspNetCore.Authentication;
using Microsoft.AspNetCore.Authentication.Cookies;
using Microsoft.AspNetCore.Identity;

namespace HappyCity.Web.Portal;

/// <summary>
/// Re-checks the portal cookie against the user store on every request (finding F1).
/// The cookie only proves who signed in. Whether that account still exists, still has the
/// same security stamp and which roles it holds now always comes from the store, so a
/// deletion, a password change or a demotion takes effect on the very next request.
/// </summary>
public static class PortalPrincipalValidator
{
    public static async Task ValidateAsync(CookieValidatePrincipalContext context)
    {
        if (context.Principal is null)
            return;

        var signIns = context.HttpContext.RequestServices.GetRequiredService<SignInManager<ApplicationUser>>();
        var user = await signIns.ValidateSecurityStampAsync(context.Principal);
        if (user is null)
        {
            // Only the application cookie exists in this app, so sign out that scheme alone
            // (SignInManager.SignOutAsync would also target unregistered external schemes).
            context.RejectPrincipal();
            await context.HttpContext.SignOutAsync(IdentityConstants.ApplicationScheme);
            return;
        }

        // Rebuild the principal from current store data so role claims are never stale.
        context.ReplacePrincipal(await signIns.CreateUserPrincipalAsync(user));
    }
}
