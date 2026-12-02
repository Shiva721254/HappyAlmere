using HappyCity.Application.Portal;
using Microsoft.AspNetCore.Identity;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.Mvc.Filters;

namespace HappyCity.Web.Portal;

public sealed class PortalFeature(bool isEnabled, bool allowHttpLoopbackCookie) : IPortalFeature
{
    public bool IsEnabled => isEnabled;
    public bool AllowHttpLoopbackCookie => allowHttpLoopbackCookie;
}

[AttributeUsage(AttributeTargets.Class | AttributeTargets.Method)]
public sealed class PortalEnabledAttribute : Attribute, IAsyncActionFilter
{
    public async Task OnActionExecutionAsync(ActionExecutingContext context, ActionExecutionDelegate next)
    {
        var feature = context.HttpContext.RequestServices.GetRequiredService<IPortalFeature>();
        if (!feature.IsEnabled)
        {
            context.Result = new NotFoundResult();
            return;
        }

        await next();
    }
}

[AttributeUsage(AttributeTargets.Class | AttributeTargets.Method)]
public sealed class PortalAuthorizeAttribute : Attribute, IAsyncActionFilter
{
    public string? Role { get; set; }

    public async Task OnActionExecutionAsync(ActionExecutingContext context, ActionExecutionDelegate next)
    {
        var feature = context.HttpContext.RequestServices.GetRequiredService<IPortalFeature>();
        if (!feature.IsEnabled)
        {
            context.Result = new NotFoundResult();
            return;
        }

        var user = context.HttpContext.User;
        if (user.Identity?.IsAuthenticated != true)
        {
            context.Result = new ChallengeResult(IdentityConstants.ApplicationScheme);
            return;
        }

        if (!string.IsNullOrEmpty(Role) && !user.IsInRole(Role))
        {
            context.Result = new ForbidResult(IdentityConstants.ApplicationScheme);
            return;
        }

        await next();
    }
}
