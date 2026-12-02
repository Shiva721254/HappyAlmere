using System.Net;
using System.Xml.Linq;
using HappyCity.Application;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.DependencyInjection.Extensions;

namespace HappyCity.FoundationTests;

public sealed class R1StratoSeoReadinessTests
{
    [Fact]
    public async Task Default_staging_mode_disallows_crawlers_and_serves_valid_sitemap_with_security_headers()
    {
        await using var factory = new FoundationFactory();
        using var client = factory.HttpsClient();

        using var robots = await client.GetAsync("/robots.txt");
        Assert.Equal(HttpStatusCode.OK, robots.StatusCode);
        Assert.Equal("text/plain", robots.Content.Headers.ContentType?.MediaType);
        var robotsBody = await robots.Content.ReadAsStringAsync();
        Assert.Contains("Disallow: /", robotsBody);
        Assert.DoesNotContain("Sitemap:", robotsBody);
        Assert.Equal("noindex, nofollow", robots.Headers.GetValues("X-Robots-Tag").Single());

        using var sitemap = await client.GetAsync("/sitemap.xml");
        Assert.Equal(HttpStatusCode.OK, sitemap.StatusCode);
        Assert.Equal("application/xml", sitemap.Content.Headers.ContentType?.MediaType);
        var xmlText = await sitemap.Content.ReadAsStringAsync();
        var doc = XDocument.Parse(xmlText);
        XNamespace ns = "http://www.sitemaps.org/schemas/sitemap/0.9";
        var locs = doc.Descendants(ns + "loc").Select(x => x.Value).ToArray();
        Assert.Contains("https://localhost:7143/", locs);
        Assert.Contains("https://localhost:7143/Home/Over", locs);
        Assert.Contains("https://localhost:7143/Home/Business", locs);
        Assert.Contains("https://localhost:7143/Home/Privacy", locs);
        Assert.Contains("https://localhost:7143/ontdek/wandeling", locs);
        Assert.Contains("script-src 'none'", sitemap.Headers.GetValues("Content-Security-Policy").Single());
    }

    [Fact]
    public async Task Enabled_indexing_mode_allows_public_pages_while_keeping_errors_and_private_paths_noindex()
    {
        await using var factory = new WebApplicationFactory<Program>().WithWebHostBuilder(builder =>
        {
            builder.UseEnvironment("Production");
            builder.UseSetting("HTTPS_PORT", "7143");
            builder.UseSetting("Seo:AllowIndexing", "true");
            builder.ConfigureServices(services =>
            {
                services.RemoveAll<IDiscoveryRepository>();
                services.AddSingleton<IDiscoveryRepository, DemoDiscoveryRepository>();
                services.RemoveAll<ICityResolver>();
                services.AddSingleton<ICityResolver, TestCityResolver>();
            });
        });

        using var client = factory.CreateClient(new WebApplicationFactoryClientOptions
        {
            BaseAddress = new Uri("https://localhost:7143"),
            AllowAutoRedirect = false
        });

        using var home = await client.GetAsync("/");
        Assert.Equal(HttpStatusCode.OK, home.StatusCode);
        Assert.Equal("index, follow", home.Headers.GetValues("X-Robots-Tag").Single());
        var homeHtml = await home.Content.ReadAsStringAsync();
        Assert.Contains("<meta name=\"robots\" content=\"index,follow\">", homeHtml);

        using var robots = await client.GetAsync("/robots.txt");
        var robotsBody = await robots.Content.ReadAsStringAsync();
        Assert.Contains("Allow: /", robotsBody);
        Assert.Contains("Disallow: /account", robotsBody);
        Assert.Contains("Disallow: /portal", robotsBody);
        Assert.Contains("Disallow: /admin", robotsBody);
        Assert.Contains("Sitemap: https://localhost:7143/sitemap.xml", robotsBody);

        // 404 responses MUST remain noindex, nofollow even when public indexing is enabled
        using var missing = await client.GetAsync("/not-found");
        Assert.Equal(HttpStatusCode.NotFound, missing.StatusCode);
        Assert.Equal("noindex, nofollow", missing.Headers.GetValues("X-Robots-Tag").Single());
    }
}
