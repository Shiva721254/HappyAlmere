namespace HappyCity.Web.Security;

public sealed class SecurityHeadersMiddleware(RequestDelegate next, SeoPolicy? seoPolicy = null)
{
    private readonly SeoPolicy _seo = seoPolicy ?? new SeoPolicy(false);

    public Task InvokeAsync(HttpContext context)
    {
        context.Response.OnStarting(() =>
        {
            var headers = context.Response.Headers;
            headers.ContentSecurityPolicy = "default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'";
            headers.XContentTypeOptions = "nosniff";
            headers.XFrameOptions = "DENY";
            headers["Referrer-Policy"] = "no-referrer";
            headers["Permissions-Policy"] = "camera=(), microphone=(), geolocation=()";
            headers["X-Robots-Tag"] = _seo.ShouldIndexResponse(context) ? "index, follow" : "noindex, nofollow";
            return Task.CompletedTask;
        });
        return next(context);
    }
}
