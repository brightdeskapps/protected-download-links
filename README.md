# Protected Download Links

Share files with links that expire, count downloads or need a sign-in.

## Get started

1. Put the file in a volume whose filesystem has no public URLs.
2. Open the plugin, press New link and choose the file.
3. Set an end date, a number of downloads or a sign-in, and save.
4. Press Copy link and send it.

## In a template

```twig
{% set file = entry.priceList.one() %}
<a href="{{ craft.protectedDownloads.url(file, {expires: '+2 hours', max: 3, user: true}) }}">Download</a>
```

`user: true` ties the link to the person who is signed in. Do not cache a page with such links.

## Sign-in

When your site has a login page (`loginPath` in config/general.php), people are sent there first. Otherwise they see a message.

## Very large files

The file passes through PHP. For files of several gigabytes, check the time limit of your server.

## Good to know

- Every started download counts, also one that breaks off. Allow one or two more than you need.
- The plugin always sends the whole file. It does not resume a download or send single parts of a video.
- In the control panel, people see only links to files they may view in Craft.
- For template links to a file in a public volume, a warning goes to Craft's log.

The interface is available in English, Brazilian Portuguese, Japanese, German, French and Spanish.

## Data and privacy

Files and links stay on your own server. The download list stores the time and the signed-in user, not the IP address. **Share anonymous usage counts** is off by default. If you turn it on, the control panel pages of the plugin send step counts and error codes to https://brightdeskapps.com/ev, without content, names or addresses.

## Support

support@brightdeskapps.com
