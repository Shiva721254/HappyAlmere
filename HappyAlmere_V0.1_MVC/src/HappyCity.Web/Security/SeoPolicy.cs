namespace HappyCity.Web.Security;

public sealed class SeoPolicy(bool allowIndexing)
{
    public bool AllowIndexing => allowIndexing;

    public bool ShouldIndexResponse(HttpContext context)
    {
        if (!allowIndexing || context.Response.StatusCode >= 400)
            return false;

        var path = context.Request.Path;
        if (path.StartsWithSegments("/account", StringComparison.OrdinalIgnoreCase)
            || path.StartsWithSegments("/portal", StringComparison.OrdinalIgnoreCase)
            || path.StartsWithSegments("/admin", StringComparison.OrdinalIgnoreCase)
            || path.StartsWithSegments("/healthz", StringComparison.OrdinalIgnoreCase)
            || path.StartsWithSegments("/Home/Error", StringComparison.OrdinalIgnoreCase)
            || path.StartsWithSegments("/Home/NotFoundPage", StringComparison.OrdinalIgnoreCase))
        {
            return false;
        }

        return true;
    }
}
