import java.nio.file.*;
import java.sql.*;
import java.util.*;
import java.util.regex.*;
import org.olap4j.*;
import org.olap4j.metadata.Member;

/** Cek OLAP tanpa GUI: menjalankan semua query di query_olap.mdx lewat Mondrian dengan driver com.mysql.cj.jdbc.Driver. Dipanggil oleh cek_olap.bat. */
public class CekMdx {
    public static void main(String[] a) throws Exception {
        String skema = a[0], mdxFile = a[1];
        String user = a.length > 2 ? a[2] : "root", pass = a.length > 3 ? a[3] : "";
        Class.forName("mondrian.olap4j.MondrianOlap4jDriver");
        String url = "jdbc:mondrian:Jdbc=jdbc:mysql://localhost:3306/umkm_dw;JdbcDrivers=com.mysql.cj.jdbc.Driver;"
            + "JdbcUser=" + user + ";JdbcPassword=" + pass + ";Catalog=file:" + skema.replace('\\', '/') + ";";
        try (Connection c = DriverManager.getConnection(url)) {
            OlapConnection oc = c.unwrap(OlapConnection.class);
            String isi = Files.readString(Path.of(mdxFile));
            String[] blok = isi.split("(?m)^-- (?=\\d+\\.)");
            int ok = 0, n = 0;
            for (String b : blok) {
                b = b.trim();
                if (b.isEmpty() || !Character.isDigit(b.charAt(0))) continue;
                String judul = b.substring(0, b.indexOf('\n')).trim();
                String q = b.substring(b.indexOf('\n')).replaceAll("(?m)^--.*$", "").trim();
                if (q.endsWith(";")) q = q.substring(0, q.length() - 1);
                n++;
                try {
                    CellSet cs = oc.createStatement().executeOlapQuery(q);
                    List<Position> baris = cs.getAxes().size() > 1 ? cs.getAxes().get(1).getPositions() : List.of();
                    int kolom = cs.getAxes().get(0).getPositions().size();
                    StringBuilder contoh = new StringBuilder();
                    if (!baris.isEmpty()) {
                        Member m = baris.get(0).getMembers().get(0);
                        contoh.append(m.getName()).append(" = ").append(cs.getCell(cs.getAxes().get(0).getPositions().get(0), baris.get(0)).getFormattedValue());
                    }
                    System.out.println("LULUS " + judul + " | " + baris.size() + " baris x " + kolom + " kolom | " + contoh);
                    ok++;
                } catch (Exception e) {
                    System.out.println("GAGAL " + judul + " | " + e);
                }
            }
            System.out.println("Hasil: " + ok + " dari " + n + " query berjalan");
        }
    }
}
