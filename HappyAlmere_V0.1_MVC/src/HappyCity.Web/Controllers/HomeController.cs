using System.Security.Claims;
using System.Text;
using System.Xml.Linq;
using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Domain;
using HappyCity.Web.Security;
using HappyCity.Web.ViewModels;
using HappyCity.Web.CityContext;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.RateLimiting;

namespace HappyCity.Web.Controllers;

public sealed class HomeController(
    IDiscoveryService discovery,
    ICityContext city,
    IPortalFeature portalFeature,
    SeoPolicy seoPolicy,
    IServiceProvider services) : Controller
{
    [HttpGet, EnableRateLimiting("search"), CityScoped]
    public async Task<IActionResult> Index(string? category, string? q, string? district, CancellationToken cancellationToken, string? cursor = null)
    {
        DiscoveryFilter filter;
        try { filter = new DiscoveryFilter(city.CitySlug, category, q, district); }
        catch (ArgumentException) { return BadRequest(); }

        try
        {
            IReadOnlyList<DiscoveryItem> items;
            string? nextCursor = null;
            if (cursor is null && filter.Query is not null)
            {
                items = await discovery.FindAsync(filter, cancellationToken);
            }
            else
            {
                var page = await discovery.FindPageAsync(filter, DiscoveryFilter.MaximumResults, cursor, cancellationToken);
                items = page.Items;
                nextCursor = page.NextCursor;
            }

            var districts = await discovery.FindDistrictsAsync(city.CitySlug, cancellationToken);
            return View(new DiscoveryViewModel(items, filter.Query, filter.Category, nextCursor, filter.District, districts));
        }
        catch (ArgumentException) { return BadRequest(); }
    }

    [HttpGet("/ontdek/{slug}"), EnableRateLimiting("search"), CityScoped]
    public async Task<IActionResult> Detail(string slug, CancellationToken cancellationToken)
    {
        if (!DiscoveryFilter.IsValidSlug(slug))
            return NotFoundPage();

        var item = await discovery.FindBySlugAsync(city.CitySlug, slug, cancellationToken);
        if (item is null)
            return NotFoundPage();

        var relatedPool = await discovery.FindAsync(new DiscoveryFilter(city.CitySlug, item.Category, null), cancellationToken);
        var related = relatedPool
            .Where(x => !string.Equals(x.Slug, item.Slug, StringComparison.Ordinal))
            .Take(3)
            .ToArray();

        var isFavorite = false;
        if (portalFeature.IsEnabled && User.Identity?.IsAuthenticated == true)
        {
            var rawId = User.FindFirstValue(ClaimTypes.NameIdentifier);
            if (Guid.TryParse(rawId, out var userId))
            {
                var favorites = services.GetService<IFavoriteRepository>();
                if (favorites is not null)
                    isFavorite = await favorites.IsFavoriteAsync(userId, city.CitySlug, item.Slug, cancellationToken);
            }
        }

        return View(new DiscoveryDetailViewModel(item, related, isFavorite));
    }

    [HttpGet("/Home/Over"), HttpGet("/over")]
    public IActionResult Over() => View();

    [HttpGet]
    public IActionResult Business() => View();

    [HttpGet]
    public IActionResult Privacy() => View();

    [HttpGet("/robots.txt")]
    public IActionResult RobotsTxt()
    {
        if (!seoPolicy.AllowIndexing)
            return Content("User-agent: *\nDisallow: /\n", "text/plain", Encoding.UTF8);

        var origin = $"{Request.Scheme}://{Request.Host.ToUriComponent()}";
        var body = string.Join('\n',
            "User-agent: *",
            "Allow: /",
            "Disallow: /account",
            "Disallow: /portal",
            "Disallow: /admin",
            "Disallow: /healthz",
            $"Sitemap: {origin}/sitemap.xml",
            "");
        return Content(body, "text/plain", Encoding.UTF8);
    }

    [HttpGet("/sitemap.xml"), EnableRateLimiting("search"), CityScoped]
    public async Task<IActionResult> SitemapXml(CancellationToken cancellationToken)
    {
        var origin = $"{Request.Scheme}://{Request.Host.ToUriComponent()}";
        var items = await discovery.FindAsync(new DiscoveryFilter(city.CitySlug, null, null), cancellationToken);
        XNamespace ns = "http://www.sitemaps.org/schemas/sitemap/0.9";
        var urls = new List<XElement>
        {
            new(ns + "url", new XElement(ns + "loc", origin + "/")),
            new(ns + "url", new XElement(ns + "loc", origin + "/Home/Over")),
            new(ns + "url", new XElement(ns + "loc", origin + "/Home/Business")),
            new(ns + "url", new XElement(ns + "loc", origin + "/Home/Privacy"))
        };

        foreach (var item in items)
        {
            if (DiscoveryFilter.IsValidSlug(item.Slug))
                urls.Add(new XElement(ns + "url", new XElement(ns + "loc", $"{origin}/ontdek/{item.Slug}")));
        }

        var doc = new XDocument(new XDeclaration("1.0", "utf-8", null), new XElement(ns + "urlset", urls));
        return Content(doc.Declaration + "\n" + doc.Root, "application/xml", Encoding.UTF8);
    }

    [HttpGet("/Home/NotFoundPage"), ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult NotFoundPage()
    {
        Response.StatusCode = StatusCodes.Status404NotFound;
        return View("NotFound");
    }

    [Route("Home/Error"), ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult Error()
    {
        Response.StatusCode = StatusCodes.Status500InternalServerError;
        return View();
    }
}
