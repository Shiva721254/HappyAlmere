namespace HappyCity.Domain;

public static class PortalStatuses
{
    public const string Pending = "pending";
    public const string Approved = "approved";
    public const string Rejected = "rejected";
    public const string Withdrawn = "withdrawn";
}

public static class PortalRoles
{
    public const string Admin = "Admin";
    public const string Business = "Business";
}

public sealed class UserFavorite
{
    public Guid Id { get; set; }
    public Guid UserId { get; set; }
    public string CitySlug { get; set; } = string.Empty;
    public string EntrySlug { get; set; } = string.Empty;
    public DateTimeOffset CreatedUtc { get; set; }
}

public sealed class BusinessSubmission
{
    public Guid Id { get; set; }
    public Guid SubmittedByUserId { get; set; }
    public string CitySlug { get; set; } = string.Empty;
    public string Title { get; set; } = string.Empty;
    public string Category { get; set; } = string.Empty;
    public string District { get; set; } = string.Empty;
    public string Description { get; set; } = string.Empty;
    public string? OfficialDomain { get; set; }
    public string? ContactNote { get; set; }
    public string Status { get; set; } = PortalStatuses.Pending;
    public string? ModeratorNote { get; set; }
    public Guid? ModeratedByUserId { get; set; }
    public DateTimeOffset CreatedUtc { get; set; }
    public DateTimeOffset UpdatedUtc { get; set; }
    public DateTimeOffset? ModeratedUtc { get; set; }
    public string? PublishedSlug { get; set; }
}

public sealed class BusinessClaim
{
    public Guid Id { get; set; }
    public Guid ClaimedByUserId { get; set; }
    public string CitySlug { get; set; } = string.Empty;
    public string EntrySlug { get; set; } = string.Empty;
    public string ClaimantRole { get; set; } = string.Empty;
    public string ProposedChanges { get; set; } = string.Empty;
    public string Status { get; set; } = PortalStatuses.Pending;
    public string? ModeratorNote { get; set; }
    public Guid? ModeratedByUserId { get; set; }
    public DateTimeOffset CreatedUtc { get; set; }
    public DateTimeOffset UpdatedUtc { get; set; }
    public DateTimeOffset? ModeratedUtc { get; set; }
}

public sealed class PortalAuditEvent
{
    public Guid Id { get; set; }
    public Guid? ActorUserId { get; set; }
    public string Action { get; set; } = string.Empty;
    public string TargetType { get; set; } = string.Empty;
    public string TargetId { get; set; } = string.Empty;
    public string Summary { get; set; } = string.Empty;
    public DateTimeOffset CreatedUtc { get; set; }
}
