using System.Security.Claims;
using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Domain;
using HappyCity.Web.CityContext;
using HappyCity.Web.Portal;
using HappyCity.Web.ViewModels;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.RateLimiting;

namespace HappyCity.Web.Controllers;

[PortalAuthorize]
public sealed class PortalController(
    IServiceProvider services,
    IDiscoveryService discovery,
    ICityContext city) : Controller
{
    private IBusinessPortalRepository PortalRepo => services.GetRequiredService<IBusinessPortalRepository>();
    private IPortalAuditRepository Audit => services.GetRequiredService<IPortalAuditRepository>();

    [HttpGet("/portal")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> Index(string? status = null, CancellationToken cancellationToken = default)
    {
        var userId = GetUserId();
        if (userId is null) return Challenge();

        var submissions = await PortalRepo.GetSubmissionsForUserAsync(userId.Value, city.CitySlug, cancellationToken);
        var claims = await PortalRepo.GetClaimsForUserAsync(userId.Value, city.CitySlug, cancellationToken);

        return View(new PortalDashboardViewModel
        {
            Submissions = submissions,
            Claims = claims,
            StatusMessage = MapStatus(status)
        });
    }

    [HttpGet("/portal/aanmelden")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public IActionResult Submit() => View(new SubmitVenueFormModel());

    [HttpPost("/portal/aanmelden")]
    [CityScoped, EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> SubmitPost(SubmitVenueFormModel model, CancellationToken cancellationToken)
    {
        var userId = GetUserId();
        if (userId is null) return Challenge();

        var error = PortalSubmissionValidation.ValidateSubmission(
            model.Title, model.Category, model.District, model.Description, model.OfficialDomain, model.ContactNote);
        if (error is not null)
        {
            model.ErrorMessage = error;
            return View("Submit", model);
        }

        var now = DateTimeOffset.UtcNow;
        var domain = string.IsNullOrWhiteSpace(model.OfficialDomain)
            ? null
            : PortalSubmissionValidation.NormalizeDomain(model.OfficialDomain);

        var submission = new BusinessSubmission
        {
            Id = Guid.NewGuid(),
            SubmittedByUserId = userId.Value,
            CitySlug = city.CitySlug,
            Title = model.Title.Trim(),
            Category = model.Category.Trim().ToLowerInvariant(),
            District = model.District.Trim(),
            Description = model.Description.Trim(),
            OfficialDomain = domain,
            ContactNote = string.IsNullOrWhiteSpace(model.ContactNote) ? null : model.ContactNote.Trim(),
            Status = PortalStatuses.Pending,
            CreatedUtc = now,
            UpdatedUtc = now
        };

        await PortalRepo.CreateSubmissionAsync(submission, cancellationToken);
        await Audit.RecordAsync(userId, "portal.submission_created", "business_submission", submission.Id.ToString("D"),
            $"Submitted '{submission.Title}' in {submission.District}.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "submitted" });
    }

    [HttpPost("/portal/submissions/{id:guid}/withdraw")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> WithdrawSubmission(Guid id, CancellationToken cancellationToken)
    {
        var userId = GetUserId();
        if (userId is null) return Challenge();

        var withdrawn = await PortalRepo.WithdrawSubmissionAsync(id, userId.Value, cancellationToken);
        if (!withdrawn)
            return NotFound();

        await Audit.RecordAsync(userId, "portal.submission_withdrawn", "business_submission", id.ToString("D"),
            "Owner withdrew pending venue submission.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "withdrawn" });
    }

    [HttpGet("/portal/claim/{slug}")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> Claim(string slug, CancellationToken cancellationToken)
    {
        if (!DiscoveryFilter.IsValidSlug(slug))
            return NotFound();

        var item = await discovery.FindBySlugAsync(city.CitySlug, slug, cancellationToken);
        if (item is null)
            return NotFound();

        return View(new ClaimVenueFormModel { EntrySlug = item.Slug, EntryTitle = item.Title });
    }

    [HttpPost("/portal/claim/{slug}")]
    [CityScoped, EnableRateLimiting("auth")]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> ClaimPost(string slug, ClaimVenueFormModel model, CancellationToken cancellationToken)
    {
        var userId = GetUserId();
        if (userId is null) return Challenge();

        if (!DiscoveryFilter.IsValidSlug(slug))
            return NotFound();

        var item = await discovery.FindBySlugAsync(city.CitySlug, slug, cancellationToken);
        if (item is null)
            return NotFound();

        model.EntrySlug = item.Slug;
        model.EntryTitle = item.Title;

        var error = PortalSubmissionValidation.ValidateClaim(model.ClaimantRole, model.ProposedChanges);
        if (error is not null)
        {
            model.ErrorMessage = error;
            return View("Claim", model);
        }

        var now = DateTimeOffset.UtcNow;
        var claim = new BusinessClaim
        {
            Id = Guid.NewGuid(),
            ClaimedByUserId = userId.Value,
            CitySlug = city.CitySlug,
            EntrySlug = item.Slug,
            ClaimantRole = model.ClaimantRole.Trim(),
            ProposedChanges = model.ProposedChanges.Trim(),
            Status = PortalStatuses.Pending,
            CreatedUtc = now,
            UpdatedUtc = now
        };

        await PortalRepo.CreateClaimAsync(claim, cancellationToken);
        await Audit.RecordAsync(userId, "portal.claim_created", "business_claim", claim.Id.ToString("D"),
            $"Claim/update requested for '{item.Slug}'.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "claimed" });
    }

    [HttpPost("/portal/claims/{id:guid}/withdraw")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> WithdrawClaim(Guid id, CancellationToken cancellationToken)
    {
        var userId = GetUserId();
        if (userId is null) return Challenge();

        var withdrawn = await PortalRepo.WithdrawClaimAsync(id, userId.Value, cancellationToken);
        if (!withdrawn)
            return NotFound();

        await Audit.RecordAsync(userId, "portal.claim_withdrawn", "business_claim", id.ToString("D"),
            "Owner withdrew pending venue claim.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "withdrawn" });
    }

    private Guid? GetUserId()
    {
        var raw = User.FindFirstValue(ClaimTypes.NameIdentifier);
        return Guid.TryParse(raw, out var id) ? id : null;
    }

    private static string? MapStatus(string? code) => code switch
    {
        "submitted" => "Je aanmelding is ontvangen en staat klaar voor redactionele beoordeling.",
        "claimed" => "Je claim of wijzigingsverzoek is ontvangen en wordt beoordeeld.",
        "withdrawn" => "Je aanvraag is ingetrokken.",
        _ => null
    };
}
