<%-- Flat menu: only the top level, e.g. for footers. Usage: $NavigationMenu('footer-menu', 'FlatMenu') --%>
<% if $Items %>
<nav class="flat-menu flat-menu--$UKey.ATT" aria-label="$Title.ATT">
    <% loop $Items %>
        <% if $URL %>
        <a class="flat-menu__link flat-menu__link--$LinkingMode<% if $ExtraClasses %> $ExtraClasses.ATT<% end_if %>" href="$URL.ATT"<% if $AltTitle %> title="$AltTitle.ATT"<% end_if %><% if $OpenInNew %> target="_blank" rel="noopener noreferrer"<% end_if %><% if $IsCurrent %> aria-current="page"<% end_if %>>$Title</a>
        <% else %>
        <span class="flat-menu__label<% if $ExtraClasses %> $ExtraClasses.ATT<% end_if %>">$Title</span>
        <% end_if %>
    <% end_loop %>
</nav>
<% end_if %>
