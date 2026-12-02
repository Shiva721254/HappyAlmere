using System.Security.Claims;
using HappyCity.Application;
using HappyCity.Application.Portal;
using HappyCity.Domain;
using HappyCity.Web.CityContext;
using HappyCity.Web.Portal;
using HappyCity.Web.ViewModels;
using Microsoft.AspNetCore.Mvc;

namespace HappyCity.Web.Controllers;

[PortalAuthorize(Role = PortalRoles.Admin)]
public sealed class AdminModerationController(
    IServiceProvider services,
    ICityContext city) : Controller
{
    private IBusinessPortalRepository PortalRepo => services.GetRequiredService<IBusinessPortalRepository>();
    private ICatalogModerationPublisher Publisher => services.GetRequiredService<ICatalogModerationPublisher>();
    private IPortalAuditRepository Audit => services.GetRequiredService<IPortalAuditRepository>();

    [HttpGet("/admin/moderatie")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> Index(string? status = null, CancellationToken cancellationToken = default)
    {
        var pendingSubmissions = await PortalRepo.GetPendingSubmissionsAsync(city.CitySlug, cancellationToken);
        var pendingClaims = await PortalRepo.GetPendingClaimsAsync(city.CitySlug, cancellationToken);
        var auditEvents = await Audit.GetRecentAsync(25, cancellationToken);

        return View(new AdminModerationViewModel
        {
            PendingSubmissions = pendingSubmissions,
            PendingClaims = pendingClaims,
            RecentAuditEvents = auditEvents,
            StatusMessage = MapStatus(status)
        });
    }

    [HttpPost("/admin/moderatie/submission/{id:guid}/approve")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> ApproveSubmission(Guid id, string? moderatorNote, CancellationToken cancellationToken)
    {
        var moderatorId = GetUserId();
        if (moderatorId is null) return Forbid();

        var existing = await PortalRepo.FindSubmissionAsync(id, cancellationToken);
        if (existing is null || existing.Status != PortalStatuses.Pending || !string.Equals(existing.CitySlug, city.CitySlug, StringComparison.Ordinal))
            return NotFound();

        var publishedSlug = await Publisher.PublishApprovedSubmissionAsync(existing, cancellationToken);
        await PortalRepo.ModerateSubmissionAsync(id, PortalStatuses.Approved, moderatorId.Value, SanitizeNote(moderatorNote), publishedSlug, cancellationToken);
        await Audit.RecordAsync(moderatorId, "moderation.submission_approved", "business_submission", id.ToString("D"),
            $"Approved '{existing.Title}' -> /ontdek/{publishedSlug}.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "sub_approved" });
    }

    [HttpPost("/admin/moderatie/submission/{id:guid}/reject")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> RejectSubmission(Guid id, string? moderatorNote, CancellationToken cancellationToken)
    {
        var moderatorId = GetUserId();
        if (moderatorId is null) return Forbid();

        var existing = await PortalRepo.FindSubmissionAsync(id, cancellationToken);
        if (existing is null || existing.Status != PortalStatuses.Pending || !string.Equals(existing.CitySlug, city.CitySlug, StringComparison.Ordinal))
            return NotFound();

        var note = SanitizeNote(moderatorNote) ?? "Afgewezen na redactionele controle.";
        await PortalRepo.ModerateSubmissionAsync(id, PortalStatuses.Rejected, moderatorId.Value, note, null, cancellationToken);
        await Audit.RecordAsync(moderatorId, "moderation.submission_rejected", "business_submission", id.ToString("D"),
            $"Rejected '{existing.Title}'.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "sub_rejected" });
    }

    [HttpPost("/admin/moderatie/claim/{id:guid}/approve")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> ApproveClaim(Guid id, string? moderatorNote, CancellationToken cancellationToken)
    {
        var moderatorId = GetUserId();
        if (moderatorId is null) return Forbid();

        var updated = await PortalRepo.ModerateClaimAsync(id, PortalStatuses.Approved, moderatorId.Value, SanitizeNote(moderatorNote), cancellationToken);
        if (updated is null) return NotFound();

        await Audit.RecordAsync(moderatorId, "moderation.claim_approved", "business_claim", id.ToString("D"),
            $"Approved claim for '{updated.EntrySlug}'.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "claim_approved" });
    }

    [HttpPost("/admin/moderatie/claim/{id:guid}/reject")]
    [CityScoped]
    [ResponseCache(NoStore = true, Location = ResponseCacheLocation.None)]
    public async Task<IActionResult> RejectClaim(Guid id, string? moderatorNote, CancellationToken cancellationToken)
    {
        var moderatorId = GetUserId();
        if (moderatorId is null) return Forbid();

        var note = SanitizeNote(moderatorNote) ?? "Claim afgewezen na redactionele controle.";
        var updated = await PortalRepo.ModerateClaimAsync(id, PortalStatuses.Rejected, moderatorId.Value, note, cancellationToken);
        if (updated is null) return NotFound();

        await Audit.RecordAsync(moderatorId, "moderation.claim_rejected", "business_claim", id.ToString("D"),
            $"Rejected claim for '{updated.EntrySlug}'.", cancellationToken);

        return RedirectToAction(nameof(Index), new { status = "claim_rejected" });
    }

    private Guid? GetUserId()
    {
        var raw = User.FindFirstValue(ClaimTypes.NameIdentifier);
        return Guid.TryParse(raw, out var id) ? id : null;
    }

    private static string? SanitizeNote(string? note)
    {
        if (string.IsNullOrWhiteSpace(note) || AccountValidation.ContainsUnsafeChars(note))
            return null;
        var trimmed = note.Trim();
        return trimmed.Length <= 400 ? trimmed : trimmed[..400];
    }

    private static string? MapStatus(string? code) => code switch
    {
        "sub_approved" => "Aanmelding goedgekeurd en gepubliceerd in het overzicht.",
        "sub_rejected" => "Aanmelding afgewezen en teruggekoppeld aan indiener.",
        "claim_approved" => "Claim/wijzigingsverzoek goedgekeurd.",
        "claim_rejected" => "Claim/wijzigingsverzoek afgewezen.",
        _ => null
    };
}
