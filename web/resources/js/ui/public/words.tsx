/** Words from Admin. The server already took out every tag it did not make itself. */
export function Words({ html }: { html: string }) {
    return <div dangerouslySetInnerHTML={{ __html: html }} className="[&_a]:font-medium [&_a]:text-action-dark [&_a]:underline [&_h2]:mt-8 [&_h2]:mb-2 [&_h2]:text-xl sm:[&_h2]:text-2xl lg:[&_h2]:text-[1.75rem] [&_h2]:font-bold [&_h3]:mt-5 [&_h3]:mb-1 [&_h3]:font-semibold [&_li]:mt-1.5 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-3 [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-6" />;
}
