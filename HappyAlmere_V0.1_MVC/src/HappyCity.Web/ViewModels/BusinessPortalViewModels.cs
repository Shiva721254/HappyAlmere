using HappyCity.Domain;

namespace HappyCity.Web.ViewModels;

public sealed class PortalDashboardViewModel
{
    public IReadOnlyList<BusinessSubmission> Submissions { get; init; } = Array.Empty<BusinessSubmission>();
    public IReadOnlyList<BusinessClaim> Claims { get; init; } = Array.Empty<BusinessClaim>();
    public string? StatusMessage { get; init; }
}

public sealed class SubmitVenueFormModel
{
    public string Title { get; set; } = string.Empty;
    public string Category { get; set; } = DiscoveryCategories.Food;
    public string District { get; set; } = "Almere Stad";
    public string Description { get; set; } = string.Empty;
    public string? OfficialDomain { get; set; }
    public string? ContactNote { get; set; }
    public string? ErrorMessage { get; set; }
}

public sealed class ClaimVenueFormModel
{
    public string EntrySlug { get; set; } = string.Empty;
    public string EntryTitle { get; set; } = string.Empty;
    public string ClaimantRole { get; set; } = string.Empty;
    public string ProposedChanges { get; set; } = string.Empty;
    public string? ErrorMessage { get; set; }
}

public sealed class AdminModerationViewModel
{
    public IReadOnlyList<BusinessSubmission> PendingSubmissions { get; init; } = Array.Empty<BusinessSubmission>();
    public IReadOnlyList<BusinessClaim> PendingClaims { get; init; } = Array.Empty<BusinessClaim>();
    public IReadOnlyList<PortalAuditEvent> RecentAuditEvents { get; init; } = Array.Empty<PortalAuditEvent>();
    public string? StatusMessage { get; init; }
}
