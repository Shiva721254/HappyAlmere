using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Infrastructure;
using HappyCity.Infrastructure.Identity;
using HappyCity.Infrastructure.Portal;
using HappyCity.Web.Portal;
using HappyCity.Web.Security;
using HappyCity.Web.CityContext;
using Microsoft.AspNetCore.Identity;
using Microsoft.AspNetCore.Mvc;
using Microsoft.EntityFrameworkCore;
using System.Globalization;
using System.Threading.RateLimiting;

var builder = WebApplication.CreateBuilder(args);
var accountsPortalEnabled = builder.Configuration.GetValue<bool>("AccountsPortal:Enabled");
var allowHttpLoopbackCookie = accountsPortalEnabled
    && builder.Configuration.GetValue<bool>("AccountsPortal:AllowHttpLoopbackCookie");
builder.Services.AddSingleton<IPortalFeature>(new PortalFeature(accountsPortalEnabled, allowHttpLoopbackCookie));
builder.Services.AddSingleton(new SeoPolicy(builder.Configuration.GetValue<bool>("Seo:AllowIndexing")));
builder.Services.AddIdentityFoundation(builder.Configuration);
if (accountsPortalEnabled)
{
    builder.Services.AddPortalPersistence(builder.Configuration);
    builder.Services.Configure<IdentityOptions>(options =>
    {
        options.Password.RequiredLength = AccountValidation.MinimumPassphraseLength;
        options.Password.RequireDigit = true;
        options.Password.RequireLowercase = true;
        options.Password.RequireUppercase = true;
        options.Password.RequireNonAlphanumeric = false;
        options.Lockout.AllowedForNewUsers = true;
        options.Lockout.MaxFailedAccessAttempts = 5;
        options.Lockout.DefaultLockoutTimeSpan = TimeSpan.FromMinutes(15);
    });
    builder.Services.AddIdentityCore<ApplicationUser>()
        .AddRoles<ApplicationRole>()
        .AddSignInManager<SignInManager<ApplicationUser>>();
    builder.Services.AddAuthentication(IdentityConstants.ApplicationScheme)
        .AddCookie(IdentityConstants.ApplicationScheme, options =>
        {
            options.Cookie.Name = allowHttpLoopbackCookie ? "HappyAlmere.Auth.Local" : "__Host-HappyAlmere.Auth";
            options.Cookie.HttpOnly = true;
            options.Cookie.SameSite = SameSiteMode.Lax;
            options.Cookie.SecurePolicy = allowHttpLoopbackCookie ? CookieSecurePolicy.SameAsRequest : CookieSecurePolicy.Always;
            options.LoginPath = "/account/login";
            options.AccessDeniedPath = "/account/denied";
            options.SlidingExpiration = true;
            options.ExpireTimeSpan = TimeSpan.FromDays(7);
            // F1: revalidate account, security stamp and roles on every request.
            options.Events.OnValidatePrincipal = PortalPrincipalValidator.ValidateAsync;
        });
    builder.Services.AddAuthorization();
    builder.Services.AddHttpContextAccessor();
}
builder.WebHost.ConfigureKestrel(options => options.AddServerHeader = false);
builder.Services.AddControllersWithViews(options =>
    options.Filters.Add(new AutoValidateAntiforgeryTokenAttribute()));
builder.Services.AddAntiforgery(options =>
{
    options.Cookie.SecurePolicy = allowHttpLoopbackCookie ? CookieSecurePolicy.SameAsRequest : CookieSecurePolicy.Always;
    options.Cookie.HttpOnly = true;
    options.Cookie.SameSite = SameSiteMode.Strict;
});
builder.Services.AddSingleton<SafeQueryTimingInterceptor>();
builder.Services.AddDbContext<HappyCityDbContext>((provider, options) => options.UseNpgsql(
    DatabaseConfiguration.RequireVerifiedTls(builder.Configuration.GetConnectionString("HappyCity")))
    .AddInterceptors(provider.GetRequiredService<SafeQueryTimingInterceptor>()));
builder.Services.AddScoped<IDiscoveryRepository, PostgresDiscoveryRepository>();
builder.Services.AddScoped<ICategoryLookup, PostgresCategoryLookup>();
var allowedLiveDomains = PostgresCityResolver.CreateAllowedLiveDomains(
    builder.Configuration.GetValue<bool>("CityResolution:AllowLiveDomains"),
    builder.Configuration.GetSection("CityResolution:AllowedLiveDomains").Get<string[]>());
builder.Services.AddScoped<ICityResolver>(provider => new PostgresCityResolver(
    provider.GetRequiredService<HappyCityDbContext>(),
    builder.Configuration.GetSection("TrustedLocalCities").Get<Dictionary<string, string>>() ?? new Dictionary<string, string>(),
    allowedLiveDomains));
builder.Services.AddScoped<IDiscoveryService, DiscoveryService>();
builder.Services.AddScoped<RequestCityContext>();
builder.Services.AddScoped<ICityContext>(provider => provider.GetRequiredService<RequestCityContext>());
builder.Services.AddRateLimiter(options =>
{
    options.RejectionStatusCode = StatusCodes.Status429TooManyRequests;
    // Use the transport peer, not user-controlled forwarded headers. Unknown peers share a budget.
    options.AddPolicy("search", context => RateLimitPartition.GetFixedWindowLimiter(
        context.Connection.RemoteIpAddress?.MapToIPv6().ToString() ?? "unknown",
        _ => new FixedWindowRateLimiterOptions
        {
            PermitLimit = 120,
            Window = TimeSpan.FromMinutes(1),
            QueueLimit = 0,
            AutoReplenishment = true
        }));
    options.AddPolicy("auth", context => RateLimitPartition.GetFixedWindowLimiter(
        context.Connection.RemoteIpAddress?.MapToIPv6().ToString() ?? "unknown",
        _ => new FixedWindowRateLimiterOptions
        {
            PermitLimit = 15,
            Window = TimeSpan.FromMinutes(5),
            QueueLimit = 0,
            AutoReplenishment = true
        }));
    options.OnRejected = (context, _) =>
    {
        if (context.Lease.TryGetMetadata(MetadataName.RetryAfter, out var retryAfter))
            context.HttpContext.Response.Headers.RetryAfter =
                Math.Max(1, Math.Ceiling(retryAfter.TotalSeconds)).ToString(CultureInfo.InvariantCulture);
        return ValueTask.CompletedTask;
    };
});

var trustedProxy = TrustedProxyConfiguration.Create(builder.Configuration);
var app = builder.Build();
if (trustedProxy is not null)
{
    app.UseForwardedHeaders(trustedProxy);
}
// Register headers before exception handling; OnStarting also covers cleared error responses.
app.UseMiddleware<SecurityHeadersMiddleware>();
if (!app.Environment.IsDevelopment())
{
    app.UseExceptionHandler("/Home/Error");
    app.UseHsts();
}
app.UseHttpsRedirection();
app.Use(async (context, next) =>
{
    await next();
    if (context.Response.StatusCode == StatusCodes.Status404NotFound
        && !context.Response.HasStarted
        && context.Response.ContentLength is null
        && string.IsNullOrEmpty(context.Response.ContentType)
        && HttpMethods.IsGet(context.Request.Method)
        && !context.Request.Path.Equals("/Home/NotFoundPage", StringComparison.OrdinalIgnoreCase))
    {
        var originalPath = context.Request.Path;
        var originalQuery = context.Request.QueryString;
        context.Request.Path = "/Home/NotFoundPage";
        context.Request.QueryString = QueryString.Empty;
        context.SetEndpoint(null);
        try
        {
            await next();
        }
        finally
        {
            context.Request.Path = originalPath;
            context.Request.QueryString = originalQuery;
        }
    }
});
app.UseStaticFiles();
app.UseRouting();
app.UseRateLimiter();
if (accountsPortalEnabled)
{
    app.UseAuthentication();
    app.UseAuthorization();
}
app.UseMiddleware<CityContextMiddleware>();
app.MapGet("/healthz", () => Results.Json(new { status = "ok" }));
app.MapControllerRoute(name: "default", pattern: "{controller=Home}/{action=Index}/{id?}");
if (accountsPortalEnabled)
{
    var bootstrapEmail = builder.Configuration["AccountsPortal:BootstrapLocalAdminEmail"];
    var bootstrapSecret = builder.Configuration["AccountsPortal:BootstrapLocalAdminSecret"];
    if (!string.IsNullOrWhiteSpace(bootstrapEmail) && !string.IsNullOrWhiteSpace(bootstrapSecret))
    {
        using var scope = app.Services.CreateScope();
        var roles = scope.ServiceProvider.GetRequiredService<RoleManager<ApplicationRole>>();
        var users = scope.ServiceProvider.GetRequiredService<UserManager<ApplicationUser>>();
        if (!await roles.RoleExistsAsync(HappyCity.Domain.PortalRoles.Admin))
        {
            await roles.CreateAsync(new ApplicationRole
            {
                Id = Guid.NewGuid(),
                Name = HappyCity.Domain.PortalRoles.Admin
            });
        }

        var existingAdmin = await users.FindByEmailAsync(bootstrapEmail.Trim());
        if (existingAdmin is null)
        {
            var adminId = Guid.NewGuid();
            var adminUser = new ApplicationUser
            {
                Id = adminId,
                UserName = adminId.ToString("N"),
                Email = bootstrapEmail.Trim(),
                EmailConfirmed = true,
                LockoutEnabled = true
            };
            var created = await users.CreateAsync(adminUser, bootstrapSecret);
            if (created.Succeeded)
                await users.AddToRoleAsync(adminUser, HappyCity.Domain.PortalRoles.Admin);
        }
        else if (!await users.IsInRoleAsync(existingAdmin, HappyCity.Domain.PortalRoles.Admin))
        {
            await users.AddToRoleAsync(existingAdmin, HappyCity.Domain.PortalRoles.Admin);
        }
    }
}
app.Run();

// Entry point for real-pipeline integration tests.
public partial class Program { }
